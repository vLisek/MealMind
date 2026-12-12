import {
  getCurrentUser,
  loginAccount,
  logoutAccount,
  refreshSessionToken,
  verifyTwoFactor as verifyTwoFactorRequest,
  type ApiAuthAdapter,
  type ApiAuthRefreshResult,
} from '../services/apiClient';
import type {
  ApiClientError,
  ApiResult,
  AuthUser,
  AuthUserPayload,
  LoginAuthenticatedPayload,
  LoginPayload,
  LoginRequest,
  SecondFactorInput,
} from '../types/api';
import {
  AUTH_REFRESH_LOCK,
  createAuthChannel,
  createTabId,
  withCrossTabRefreshLock,
  type AuthBroadcastMessage,
  type AuthChannelHandle,
} from './authSync';

export type AuthStatus =
  'initializing' | 'unauthenticated' | 'two_factor_required' | 'authenticated';

export interface TwoFactorChallengeState {
  expiresAt: number;
  redirectTo?: string;
}

export interface SessionNotice {
  kind: 'info' | 'success' | 'warning' | 'error';
  message: string;
  email?: string;
}

export interface AuthState {
  status: AuthStatus;
  user: AuthUser | null;
  sessionExpiresAt: string | null;
  twoFactorChallenge: TwoFactorChallengeState | null;
  sessionNotice: SessionNotice | null;
}

export interface LogoutOutcome {
  ok: boolean;
  error?: ApiClientError;
}

const REFRESH_INVALIDATION_CODES: ReadonlySet<string> = new Set([
  'invalid_refresh_token',
  'refresh_token_reused',
  'session_expired',
  'session_revoked',
  'unauthenticated',
]);

const CHALLENGE_TERMINAL_CODES: ReadonlySet<string> = new Set([
  'invalid_challenge',
  'challenge_expired',
]);

const SESSION_INVALIDATED_NOTICE: SessionNotice = {
  kind: 'warning',
  message: 'Twoja sesja wygasła lub została unieważniona. Zaloguj się ponownie.',
};

const SESSION_REUSED_NOTICE: SessionNotice = {
  kind: 'error',
  message:
    'Wykryto problem z bezpieczeństwem sesji i została ona unieważniona. Zaloguj się ponownie.',
};

function createInitialState(): AuthState {
  return {
    status: 'initializing',
    user: null,
    sessionExpiresAt: null,
    twoFactorChallenge: null,
    sessionNotice: null,
  };
}

function noticeForInvalidation(error?: ApiClientError): SessionNotice {
  if (error?.code === 'refresh_token_reused') {
    return SESSION_REUSED_NOTICE;
  }

  return SESSION_INVALIDATED_NOTICE;
}

export class AuthCoordinator {
  private state: AuthState = createInitialState();
  private readonly listeners = new Set<() => void>();
  private readonly tabId = createTabId();

  /** Access JWT and 2FA challenge token live strictly in memory, never in storage or state snapshots. */
  private accessToken: string | null = null;
  private challengeToken: string | null = null;

  /** Monotonic counter incremented on every login, logout or session invalidation to drop stale responses. */
  private sessionEpoch = 0;

  /** Single-flight promises shared across concurrent callers and React StrictMode double-mounts. */
  private inFlightBootstrap: Promise<void> | null = null;
  private inFlightRefresh: Promise<ApiAuthRefreshResult> | null = null;

  private isLoggingOut = false;
  private isSuspendedForPostAction = false;
  private channel: AuthChannelHandle | null = null;

  getState = (): AuthState => this.state;

  subscribe = (listener: () => void): (() => void) => {
    this.listeners.add(listener);

    return () => {
      this.listeners.delete(listener);
    };
  };

  connectChannel(): void {
    if (this.channel) {
      return;
    }

    this.channel = createAuthChannel((message) => {
      this.handleBroadcastMessage(message);
    });
  }

  disconnectChannel(): void {
    this.channel?.close();
    this.channel = null;
  }

  createApiAdapter(): ApiAuthAdapter {
    return {
      getAccessToken: () => this.accessToken,
      refreshAccessToken: (failedAccessToken) => this.refreshAccessToken(failedAccessToken),
      onSessionInvalidated: (error) => this.handleSessionInvalidated(error),
    };
  }

  bootstrap(): Promise<void> {
    if (this.state.status !== 'initializing') {
      return Promise.resolve();
    }

    if (this.inFlightBootstrap) {
      return this.inFlightBootstrap;
    }

    const startEpoch = this.sessionEpoch;

    const bootstrapPromise = (async () => {
      const refreshResult = await this.refreshAccessToken(null);

      if (this.sessionEpoch !== startEpoch || this.isLoggingOut) {
        return;
      }

      if (!refreshResult.ok) {
        this.accessToken = null;
        this.setState({
          status: 'unauthenticated',
          user: null,
          sessionExpiresAt: null,
          twoFactorChallenge: null,
        });
        return;
      }

      const meResult = await getCurrentUser({
        accessToken: refreshResult.accessToken,
        retryOnAuthError: false,
      });

      if (this.sessionEpoch !== startEpoch || this.isLoggingOut) {
        return;
      }

      if (!meResult.ok) {
        this.accessToken = null;
        this.setState({
          status: 'unauthenticated',
          user: null,
          sessionExpiresAt: null,
          twoFactorChallenge: null,
        });
        return;
      }

      this.setState({
        status: 'authenticated',
        user: meResult.data.user,
        twoFactorChallenge: null,
      });
    })().finally(() => {
      if (this.inFlightBootstrap === bootstrapPromise) {
        this.inFlightBootstrap = null;
      }
    });

    this.inFlightBootstrap = bootstrapPromise;
    return bootstrapPromise;
  }

  refreshAccessToken(failedAccessToken: string | null): Promise<ApiAuthRefreshResult> {
    if (this.isLoggingOut || this.isSuspendedForPostAction) {
      return Promise.resolve({
        ok: false,
        sessionInvalidated: false,
        error: {
          kind: 'api_error',
          status: 401,
          code: 'session_revoked',
          message: 'Session is no longer active.',
        },
      });
    }

    if (this.accessToken !== null && this.accessToken !== failedAccessToken) {
      return Promise.resolve({ ok: true, accessToken: this.accessToken });
    }

    if (this.inFlightRefresh) {
      return this.inFlightRefresh;
    }

    const startEpoch = this.sessionEpoch;

    const refreshPromise: Promise<ApiAuthRefreshResult> = withCrossTabRefreshLock(
      AUTH_REFRESH_LOCK,
      async (): Promise<ApiAuthRefreshResult> => {
        if (
          this.sessionEpoch !== startEpoch ||
          this.isLoggingOut ||
          this.isSuspendedForPostAction
        ) {
          return {
            ok: false,
            sessionInvalidated: false,
            error: {
              kind: 'request_aborted',
              message: 'Session changed before refresh could run.',
            },
          };
        }

        // Another tab may have rotated and broadcast a fresh access JWT while we waited on the lock.
        if (this.accessToken !== null && this.accessToken !== failedAccessToken) {
          return { ok: true, accessToken: this.accessToken };
        }

        const result = await refreshSessionToken();

        if (
          this.sessionEpoch !== startEpoch ||
          this.isLoggingOut ||
          this.isSuspendedForPostAction
        ) {
          return {
            ok: false,
            sessionInvalidated: false,
            error: {
              kind: 'request_aborted',
              message: 'Session changed while refresh was in flight.',
            },
          };
        }

        if (result.ok) {
          this.accessToken = result.data.access_token;
          this.setState({
            sessionExpiresAt: result.data.session_expires_at,
          });

          this.channel?.post({
            type: 'session_refreshed',
            tabId: this.tabId,
            accessToken: result.data.access_token,
            sessionExpiresAt: result.data.session_expires_at,
            refreshedAt: Date.now(),
          });

          return { ok: true, accessToken: result.data.access_token };
        }

        const isTerminalInvalidation =
          result.error.kind === 'api_error' &&
          ((result.error.status === 401 &&
            typeof result.error.code === 'string' &&
            REFRESH_INVALIDATION_CODES.has(result.error.code)) ||
            (result.error.status === 403 && result.error.code === 'csrf_failed'));

        return {
          ok: false,
          error: result.error,
          sessionInvalidated: isTerminalInvalidation,
        };
      },
    ).finally(() => {
      if (this.inFlightRefresh === refreshPromise) {
        this.inFlightRefresh = null;
      }
    });

    this.inFlightRefresh = refreshPromise;
    return refreshPromise;
  }

  async login(payload: LoginRequest, redirectTo?: string): Promise<ApiResult<LoginPayload>> {
    const result = await loginAccount(payload);

    if (!result.ok) {
      return result;
    }

    if (result.data.two_factor_required) {
      this.sessionEpoch += 1;
      this.isSuspendedForPostAction = false;
      this.accessToken = null;
      this.challengeToken = result.data.challenge_token;

      this.setState({
        status: 'two_factor_required',
        user: null,
        sessionExpiresAt: null,
        twoFactorChallenge: {
          expiresAt: Date.now() + result.data.expires_in * 1000,
          redirectTo,
        },
        sessionNotice: null,
      });

      return result;
    }

    this.establishSession(result.data);
    return result;
  }

  async verifyTwoFactor(input: SecondFactorInput): Promise<ApiResult<LoginAuthenticatedPayload>> {
    if (!this.challengeToken) {
      return {
        ok: false,
        error: {
          kind: 'api_error',
          status: 401,
          code: 'invalid_challenge',
          message: 'No active two-factor challenge.',
        },
      };
    }

    const activeChallengeToken = this.challengeToken;
    const startEpoch = this.sessionEpoch;

    const result = await verifyTwoFactorRequest({
      challenge_token: activeChallengeToken,
      ...input,
    });

    if (this.sessionEpoch !== startEpoch) {
      return {
        ok: false,
        error: {
          kind: 'request_aborted',
          message: 'Authentication state changed during verification.',
        },
      };
    }

    if (!result.ok) {
      if (
        result.error.kind === 'api_error' &&
        typeof result.error.code === 'string' &&
        CHALLENGE_TERMINAL_CODES.has(result.error.code)
      ) {
        this.challengeToken = null;
        this.setState({
          status: 'unauthenticated',
          twoFactorChallenge: null,
          sessionNotice: {
            kind: 'warning',
            message:
              result.error.code === 'challenge_expired'
                ? 'Czas na wpisanie kodu weryfikacyjnego minął (5 minut). Zaloguj się ponownie od początku.'
                : 'Sesja weryfikacji dwuetapowej jest nieprawidłowa lub wyczerpano limit 5 prób. Zaloguj się ponownie od początku.',
          },
        });
      }

      return result;
    }

    this.establishSession(result.data);
    return result;
  }

  cancelTwoFactorChallenge(): void {
    this.sessionEpoch += 1;
    this.challengeToken = null;

    if (this.state.status === 'two_factor_required') {
      this.setState({
        status: 'unauthenticated',
        user: null,
        sessionExpiresAt: null,
        twoFactorChallenge: null,
      });
    }
  }

  async logout(): Promise<LogoutOutcome> {
    this.isLoggingOut = true;
    this.isSuspendedForPostAction = false;
    this.sessionEpoch += 1;
    this.accessToken = null;
    this.challengeToken = null;

    let outcome: LogoutOutcome;

    try {
      const result = await logoutAccount();
      outcome = result.ok ? { ok: true } : { ok: false, error: result.error };
    } finally {
      this.isLoggingOut = false;
    }

    const notice: SessionNotice = outcome.ok
      ? { kind: 'info', message: 'Wylogowano pomyślnie.' }
      : {
          kind: 'warning',
          message:
            'Wylogowano lokalnie, ale nie udało się potwierdzić zakończenia sesji na serwerze.',
        };

    this.setState({
      status: 'unauthenticated',
      user: null,
      sessionExpiresAt: null,
      twoFactorChallenge: null,
      sessionNotice: notice,
    });

    this.channel?.post({
      type: 'logged_out',
      tabId: this.tabId,
      reason: 'logout',
    });

    return outcome;
  }

  async refreshUser(): Promise<ApiResult<AuthUserPayload>> {
    const startEpoch = this.sessionEpoch;
    const result = await getCurrentUser();

    if (result.ok && this.sessionEpoch === startEpoch && this.state.status === 'authenticated') {
      this.setState({ user: result.data.user });
    }

    return result;
  }

  /**
   * Used after backend operations that invalidate the current session while the UI
   * must display one-time sensitive output (e.g. 2FA recovery codes) before redirecting.
   */
  suspendSessionForPostAction(): void {
    this.isSuspendedForPostAction = true;
    this.sessionEpoch += 1;
    this.accessToken = null;
    this.challengeToken = null;

    this.channel?.post({
      type: 'logged_out',
      tabId: this.tabId,
      reason: 'session_invalidated',
    });
  }

  clearLocalSession(notice: SessionNotice | null = null, broadcast = true): void {
    this.isSuspendedForPostAction = false;
    this.sessionEpoch += 1;
    this.accessToken = null;
    this.challengeToken = null;

    this.setState({
      status: 'unauthenticated',
      user: null,
      sessionExpiresAt: null,
      twoFactorChallenge: null,
      sessionNotice: notice,
    });

    if (broadcast) {
      this.channel?.post({
        type: 'logged_out',
        tabId: this.tabId,
        reason: 'logout',
      });
    }
  }

  clearSessionNotice(): void {
    if (this.state.sessionNotice !== null) {
      this.setState({ sessionNotice: null });
    }
  }

  private establishSession(payload: LoginAuthenticatedPayload): void {
    this.sessionEpoch += 1;
    this.isSuspendedForPostAction = false;
    this.accessToken = payload.access_token;
    this.challengeToken = null;

    const sessionExpiresAt = payload.session_expires_at ?? null;

    this.setState({
      status: 'authenticated',
      user: payload.user,
      sessionExpiresAt,
      twoFactorChallenge: null,
      sessionNotice: null,
    });

    this.channel?.post({
      type: 'session_established',
      tabId: this.tabId,
      accessToken: payload.access_token,
      sessionExpiresAt,
      user: payload.user,
    });
  }

  private handleSessionInvalidated(error: ApiClientError): void {
    if (this.isSuspendedForPostAction || this.isLoggingOut) {
      return;
    }

    const wasAuthenticated = this.state.status === 'authenticated';
    this.sessionEpoch += 1;
    this.accessToken = null;
    this.challengeToken = null;

    this.setState({
      status: 'unauthenticated',
      user: null,
      sessionExpiresAt: null,
      twoFactorChallenge: null,
      sessionNotice: wasAuthenticated ? noticeForInvalidation(error) : this.state.sessionNotice,
    });

    if (wasAuthenticated) {
      this.channel?.post({
        type: 'logged_out',
        tabId: this.tabId,
        reason: 'session_invalidated',
      });
    }
  }

  private handleBroadcastMessage(message: AuthBroadcastMessage): void {
    if (message.tabId === this.tabId) {
      return;
    }

    if (message.type === 'session_refreshed') {
      if (this.isSuspendedForPostAction || this.isLoggingOut) {
        return;
      }

      this.accessToken = message.accessToken;
      this.setState({ sessionExpiresAt: message.sessionExpiresAt });
      return;
    }

    if (message.type === 'session_established') {
      this.sessionEpoch += 1;
      this.isSuspendedForPostAction = false;
      this.accessToken = message.accessToken;
      this.challengeToken = null;

      this.setState({
        status: 'authenticated',
        user: message.user,
        sessionExpiresAt: message.sessionExpiresAt,
        twoFactorChallenge: null,
        sessionNotice: null,
      });
      return;
    }

    if (message.type === 'logged_out') {
      if (this.isSuspendedForPostAction) {
        return;
      }

      const wasAuthenticated = this.state.status === 'authenticated';
      this.sessionEpoch += 1;
      this.accessToken = null;
      this.challengeToken = null;

      this.setState({
        status: 'unauthenticated',
        user: null,
        sessionExpiresAt: null,
        twoFactorChallenge: null,
        sessionNotice:
          wasAuthenticated && message.reason === 'session_invalidated'
            ? SESSION_INVALIDATED_NOTICE
            : null,
      });
    }
  }

  private setState(patch: Partial<AuthState>): void {
    this.state = { ...this.state, ...patch };
    this.listeners.forEach((listener) => listener());
  }
}

export function createAuthCoordinator(): AuthCoordinator {
  return new AuthCoordinator();
}
