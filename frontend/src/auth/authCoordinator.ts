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
  createSessionId,
  createTabId,
  withCrossTabRefreshLock,
  withOptionalCrossTabLock,
  type AuthBroadcastMessage,
  type AuthChannelHandle,
} from './authSync';
import { getApiErrorMessage } from './errorMessages';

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
  sessionEpoch: number;
  user: AuthUser | null;
  sessionExpiresAt: string | null;
  twoFactorChallenge: TwoFactorChallengeState | null;
  sessionNotice: SessionNotice | null;
}

export interface LogoutOutcome {
  ok: boolean;
  error?: ApiClientError;
}

interface InFlightRefreshEntry {
  epoch: number;
  promise: Promise<ApiAuthRefreshResult>;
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

const MAX_TERMINATED_SESSION_HISTORY = 100;

function createInitialState(): AuthState {
  return {
    status: 'initializing',
    sessionEpoch: 0,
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

function createCoordinationError(reason: 'unavailable' | 'acquire_failed'): ApiClientError {
  if (reason === 'unavailable') {
    return {
      kind: 'auth_coordination_error',
      code: 'web_locks_unavailable',
      message: 'Web Locks API is unavailable for safe cross-tab refresh coordination.',
    };
  }

  return {
    kind: 'auth_coordination_error',
    code: 'web_locks_failed',
    message: 'Failed to acquire cross-tab lock for authentication operation.',
  };
}

export class AuthCoordinator {
  private state: AuthState = createInitialState();
  private readonly listeners = new Set<() => void>();
  private readonly tabId = createTabId();

  /** Access JWT and 2FA challenge token live strictly in memory, never in storage or state snapshots. */
  private accessToken: string | null = null;
  private challengeToken: string | null = null;

  /**
   * Monotonic counter incremented on every session boundary (login, re-login, logout,
   * invalidation, cross-tab session switch, post-action suspension). Unchanged on
   * normal access JWT renewal within the same session.
   */
  private sessionEpoch = 0;

  /** Client-side identifier of the current session generation shared across tabs via BroadcastChannel. */
  private currentSessionId: string | null = null;
  private currentSessionEstablishedAt = 0;
  private lastEventTimestamp = 0;
  private readonly terminatedSessionIds = new Set<string>();

  /** Single-flight promises shared across concurrent callers within the same session epoch. */
  private inFlightBootstrap: Promise<void> | null = null;
  private inFlightRefresh: InFlightRefreshEntry | null = null;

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
      getSessionEpoch: () => this.sessionEpoch,
      refreshAccessToken: (failedAccessToken, expectedSessionEpoch) =>
        this.refreshAccessToken(failedAccessToken, expectedSessionEpoch),
      onSessionInvalidated: (error, expectedSessionEpoch) =>
        this.handleSessionInvalidated(error, expectedSessionEpoch),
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
      const refreshResult = await this.refreshAccessToken(null, startEpoch);

      if (this.sessionEpoch !== startEpoch || this.isLoggingOut) {
        return;
      }

      if (!refreshResult.ok) {
        this.accessToken = null;
        this.currentSessionId = null;
        this.setState({
          status: 'unauthenticated',
          user: null,
          sessionExpiresAt: null,
          twoFactorChallenge: null,
          ...(refreshResult.error.kind === 'auth_coordination_error'
            ? {
                sessionNotice: {
                  kind: 'warning',
                  message: getApiErrorMessage(refreshResult.error),
                },
              }
            : {}),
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
        this.currentSessionId = null;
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

  refreshAccessToken(
    failedAccessToken: string | null,
    expectedSessionEpoch?: number,
  ): Promise<ApiAuthRefreshResult> {
    const targetEpoch = expectedSessionEpoch ?? this.sessionEpoch;

    if (targetEpoch !== this.sessionEpoch || this.isLoggingOut || this.isSuspendedForPostAction) {
      return Promise.resolve({
        ok: false,
        sessionInvalidated: false,
        error: {
          kind: 'request_aborted',
          message: 'Session changed before refresh could start.',
        },
      });
    }

    if (this.accessToken !== null && this.accessToken !== failedAccessToken) {
      return Promise.resolve({ ok: true, accessToken: this.accessToken });
    }

    if (this.inFlightRefresh && this.inFlightRefresh.epoch === targetEpoch) {
      return this.inFlightRefresh.promise;
    }

    const refreshPromise: Promise<ApiAuthRefreshResult> =
      (async (): Promise<ApiAuthRefreshResult> => {
        const lockOutcome = await withCrossTabRefreshLock(
          AUTH_REFRESH_LOCK,
          async (): Promise<ApiAuthRefreshResult> => {
            if (
              this.sessionEpoch !== targetEpoch ||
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

            // Another tab may have rotated and broadcast a fresh access JWT for THIS SAME session
            // while we waited on the cross-tab lock.
            if (this.accessToken !== null && this.accessToken !== failedAccessToken) {
              return { ok: true, accessToken: this.accessToken };
            }

            const result = await refreshSessionToken();

            if (
              this.sessionEpoch !== targetEpoch ||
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
              const now = this.nextTimestamp();
              if (this.currentSessionId === null) {
                this.currentSessionId = createSessionId();
                this.currentSessionEstablishedAt = now;
              }

              this.accessToken = result.data.access_token;
              this.setState({
                sessionExpiresAt: result.data.session_expires_at,
              });

              this.channel?.post({
                type: 'session_refreshed',
                tabId: this.tabId,
                sessionId: this.currentSessionId,
                accessToken: result.data.access_token,
                sessionExpiresAt: result.data.session_expires_at,
                refreshedAt: Date.now(),
                emittedAt: now,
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
        );

        if (!lockOutcome.ok) {
          const coordinationError = createCoordinationError(lockOutcome.reason);
          if (
            this.sessionEpoch === targetEpoch &&
            !this.isLoggingOut &&
            !this.isSuspendedForPostAction &&
            this.state.status === 'authenticated'
          ) {
            this.setState({
              sessionNotice: {
                kind: 'warning',
                message: getApiErrorMessage(coordinationError),
              },
            });
          }

          return {
            ok: false,
            error: coordinationError,
            sessionInvalidated: false,
          };
        }

        return lockOutcome.value;
      })().finally(() => {
        if (this.inFlightRefresh?.promise === refreshPromise) {
          this.inFlightRefresh = null;
        }
      });

    this.inFlightRefresh = { epoch: targetEpoch, promise: refreshPromise };
    return refreshPromise;
  }

  async login(payload: LoginRequest, redirectTo?: string): Promise<ApiResult<LoginPayload>> {
    const startEpoch = this.sessionEpoch;

    const lockOutcome = await withOptionalCrossTabLock(AUTH_REFRESH_LOCK, async () => {
      if (this.sessionEpoch !== startEpoch) {
        return {
          ok: false as const,
          error: {
            kind: 'request_aborted' as const,
            message: 'Authentication state changed before login could run.',
          },
        };
      }

      const result = await loginAccount(payload);

      if (this.sessionEpoch !== startEpoch) {
        return {
          ok: false as const,
          error: {
            kind: 'request_aborted' as const,
            message: 'Authentication state changed while login was in flight.',
          },
        };
      }

      if (!result.ok) {
        return result;
      }

      if (result.data.two_factor_required) {
        this.advanceSessionEpoch();
        this.isSuspendedForPostAction = false;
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
    });

    if (!lockOutcome.ok) {
      return { ok: false, error: createCoordinationError(lockOutcome.reason) };
    }

    return lockOutcome.value;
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

    const lockOutcome = await withOptionalCrossTabLock(AUTH_REFRESH_LOCK, async () => {
      if (this.sessionEpoch !== startEpoch) {
        return {
          ok: false as const,
          error: {
            kind: 'request_aborted' as const,
            message: 'Authentication state changed before verification could run.',
          },
        };
      }

      const result = await verifyTwoFactorRequest({
        challenge_token: activeChallengeToken,
        ...input,
      });

      if (this.sessionEpoch !== startEpoch) {
        return {
          ok: false as const,
          error: {
            kind: 'request_aborted' as const,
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
          this.advanceSessionEpoch();
          this.setState({
            status: 'unauthenticated',
            user: null,
            sessionExpiresAt: null,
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
    });

    if (!lockOutcome.ok) {
      return { ok: false, error: createCoordinationError(lockOutcome.reason) };
    }

    return lockOutcome.value;
  }

  cancelTwoFactorChallenge(): void {
    this.advanceSessionEpoch();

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
    const loggedOutSessionId = this.currentSessionId;
    this.isLoggingOut = true;
    this.isSuspendedForPostAction = false;
    this.advanceSessionEpoch();
    const logoutEpoch = this.sessionEpoch;

    let outcome: LogoutOutcome;

    try {
      const lockOutcome = await withOptionalCrossTabLock(AUTH_REFRESH_LOCK, async () => {
        const result = await logoutAccount();
        return result.ok ? { ok: true } : { ok: false, error: result.error };
      });

      if (lockOutcome.ok) {
        outcome = lockOutcome.value;
      } else {
        // Never trap the user logged in if Web Locks fails to acquire during logout.
        const fallbackResult = await logoutAccount();
        outcome = fallbackResult.ok ? { ok: true } : { ok: false, error: fallbackResult.error };
      }
    } finally {
      this.isLoggingOut = false;
    }

    if (this.sessionEpoch !== logoutEpoch) {
      return outcome;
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
      sessionId: loggedOutSessionId,
      reason: 'logout',
      emittedAt: this.nextTimestamp(),
    });

    return outcome;
  }

  async refreshUser(): Promise<ApiResult<AuthUserPayload>> {
    const startEpoch = this.sessionEpoch;
    const result = await getCurrentUser();

    if (this.sessionEpoch !== startEpoch) {
      return {
        ok: false,
        error: {
          kind: 'request_aborted',
          message: 'Session changed while refreshing user profile.',
        },
      };
    }

    if (result.ok && this.state.status === 'authenticated') {
      this.setState({ user: result.data.user });
    }

    return result;
  }

  /**
   * Used after backend operations that invalidate the current session while the UI
   * must display one-time sensitive output (e.g. 2FA recovery codes) before redirecting.
   */
  suspendSessionForPostAction(): void {
    const suspendedSessionId = this.currentSessionId;
    this.isSuspendedForPostAction = true;
    this.advanceSessionEpoch();
    this.setState({ sessionEpoch: this.sessionEpoch });

    this.channel?.post({
      type: 'logged_out',
      tabId: this.tabId,
      sessionId: suspendedSessionId,
      reason: 'session_invalidated',
      emittedAt: this.nextTimestamp(),
    });
  }

  clearLocalSession(notice: SessionNotice | null = null, broadcast = true): void {
    const clearedSessionId = this.currentSessionId;
    this.isSuspendedForPostAction = false;
    this.advanceSessionEpoch();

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
        sessionId: clearedSessionId,
        reason: 'logout',
        emittedAt: this.nextTimestamp(),
      });
    }
  }

  clearSessionNotice(): void {
    if (this.state.sessionNotice !== null) {
      this.setState({ sessionNotice: null });
    }
  }

  private nextTimestamp(): number {
    const now = Date.now();
    this.lastEventTimestamp = now > this.lastEventTimestamp ? now : this.lastEventTimestamp + 1;
    return this.lastEventTimestamp;
  }

  private rememberTerminatedSession(sessionId: string | null): void {
    if (!sessionId) {
      return;
    }

    this.terminatedSessionIds.add(sessionId);

    if (this.terminatedSessionIds.size > MAX_TERMINATED_SESSION_HISTORY) {
      const oldest = this.terminatedSessionIds.values().next().value;
      if (oldest !== undefined) {
        this.terminatedSessionIds.delete(oldest);
      }
    }
  }

  private advanceSessionEpoch(): void {
    this.rememberTerminatedSession(this.currentSessionId);
    this.sessionEpoch += 1;
    this.currentSessionId = null;
    this.accessToken = null;
    this.challengeToken = null;
    this.inFlightRefresh = null;
  }

  private establishSession(payload: LoginAuthenticatedPayload): void {
    this.advanceSessionEpoch();
    this.isSuspendedForPostAction = false;

    const newSessionId = createSessionId();
    const emittedAt = this.nextTimestamp();

    this.currentSessionId = newSessionId;
    this.currentSessionEstablishedAt = emittedAt;
    this.accessToken = payload.access_token;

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
      sessionId: newSessionId,
      accessToken: payload.access_token,
      sessionExpiresAt,
      user: payload.user,
      emittedAt,
    });
  }

  private handleSessionInvalidated(error: ApiClientError, expectedSessionEpoch?: number): void {
    if (this.isSuspendedForPostAction || this.isLoggingOut) {
      return;
    }

    if (expectedSessionEpoch !== undefined && expectedSessionEpoch !== this.sessionEpoch) {
      return;
    }

    const wasAuthenticated = this.state.status === 'authenticated';
    const invalidatedSessionId = this.currentSessionId;
    this.advanceSessionEpoch();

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
        sessionId: invalidatedSessionId,
        reason: 'session_invalidated',
        emittedAt: this.nextTimestamp(),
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

      if (this.terminatedSessionIds.has(message.sessionId)) {
        return;
      }

      // During bootstrap (`initializing`) with no known session yet, adopt the refreshed session
      // produced by the peer tab holding the refresh lock.
      if (this.currentSessionId === null) {
        if (this.state.status !== 'initializing') {
          return;
        }

        this.currentSessionId = message.sessionId;
        this.currentSessionEstablishedAt = message.emittedAt;
        this.accessToken = message.accessToken;
        this.setState({ sessionExpiresAt: message.sessionExpiresAt });
        return;
      }

      // Reject delayed refresh broadcasts originating from a different session generation.
      if (message.sessionId !== this.currentSessionId) {
        return;
      }

      this.accessToken = message.accessToken;
      this.setState({ sessionExpiresAt: message.sessionExpiresAt });
      return;
    }

    if (message.type === 'session_established') {
      if (this.terminatedSessionIds.has(message.sessionId)) {
        return;
      }

      if (message.sessionId === this.currentSessionId) {
        return;
      }

      // Drop stale `session_established` broadcasts older than the active session.
      if (this.currentSessionId !== null && message.emittedAt < this.currentSessionEstablishedAt) {
        return;
      }

      this.advanceSessionEpoch();
      this.isSuspendedForPostAction = false;
      this.currentSessionId = message.sessionId;
      this.currentSessionEstablishedAt = message.emittedAt;
      this.accessToken = message.accessToken;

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
      this.rememberTerminatedSession(message.sessionId);

      if (this.isSuspendedForPostAction) {
        return;
      }

      // Ignore delayed logout broadcasts targeting an older session.
      if (
        message.sessionId !== null &&
        this.currentSessionId !== null &&
        message.sessionId !== this.currentSessionId
      ) {
        return;
      }

      if (
        message.sessionId === null &&
        this.currentSessionId !== null &&
        message.emittedAt < this.currentSessionEstablishedAt
      ) {
        return;
      }

      const wasAuthenticated = this.state.status === 'authenticated';
      this.advanceSessionEpoch();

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
    this.state = { ...this.state, ...patch, sessionEpoch: this.sessionEpoch };
    this.listeners.forEach((listener) => listener());
  }
}

export function createAuthCoordinator(): AuthCoordinator {
  return new AuthCoordinator();
}
