import { StrictMode } from 'react';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createTask, getCurrentUser, resetApiAuth } from '../services/apiClient';
import type { AuthUser } from '../types/api';
import { withCrossTabRefreshLock } from './authSync';
import {
  AUTH_BROADCAST_CHANNEL,
  AUTH_REFRESH_LOCK,
  AuthProvider,
  createAuthCoordinator,
  useAuth,
} from './index';

const SAMPLE_USER: AuthUser = {
  id: 11,
  name: 'Jan Kowalski',
  email: 'jan@example.com',
  role: 'user',
  two_factor_enabled: false,
};

function jsonResponse(body: unknown, status = 200, headers: Record<string, string> = {}): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json', ...headers },
  });
}

function createDeferred<T>() {
  let resolve!: (value: T) => void;
  let reject!: (reason?: unknown) => void;
  const promise = new Promise<T>((res, rej) => {
    resolve = res;
    reject = rej;
  });
  return { promise, resolve, reject };
}

class FakeBroadcastChannel {
  static instances = new Map<string, Set<FakeBroadcastChannel>>();

  readonly name: string;
  private readonly listeners = new Set<(event: MessageEvent) => void>();

  constructor(name: string) {
    this.name = name;
    const group = FakeBroadcastChannel.instances.get(name) ?? new Set();
    group.add(this);
    FakeBroadcastChannel.instances.set(name, group);
  }

  addEventListener(_type: string, listener: (event: MessageEvent) => void) {
    this.listeners.add(listener);
  }

  removeEventListener(_type: string, listener: (event: MessageEvent) => void) {
    this.listeners.delete(listener);
  }

  postMessage(data: unknown) {
    const group = FakeBroadcastChannel.instances.get(this.name);
    if (!group) {
      return;
    }

    group.forEach((peer) => {
      if (peer === this) {
        return;
      }

      const event = new MessageEvent('message', { data });
      peer.listeners.forEach((listener) => listener(event));
    });
  }

  close() {
    FakeBroadcastChannel.instances.get(this.name)?.delete(this);
    this.listeners.clear();
  }
}

const originalBroadcastChannel = globalThis.BroadcastChannel;
const originalLocksDescriptor = Object.getOwnPropertyDescriptor(navigator, 'locks');

function installFakeBroadcastChannel() {
  FakeBroadcastChannel.instances.clear();
  Object.defineProperty(globalThis, 'BroadcastChannel', {
    writable: true,
    configurable: true,
    value: FakeBroadcastChannel,
  });
}

function installFakeWebLocks() {
  const queues = new Map<string, Promise<void>>();

  const request = vi.fn(async (name: string, callback: () => Promise<unknown>) => {
    const previous = queues.get(name) ?? Promise.resolve();
    let release!: () => void;
    const next = new Promise<void>((resolve) => {
      release = resolve;
    });
    queues.set(
      name,
      previous.then(() => next),
    );

    await previous;
    try {
      return await callback();
    } finally {
      release();
    }
  });

  Object.defineProperty(navigator, 'locks', {
    writable: true,
    configurable: true,
    value: { request },
  });

  return request;
}

function AuthConsumer() {
  const auth = useAuth();

  return (
    <div>
      <p data-testid="status">{auth.status}</p>
      <p data-testid="user">{auth.user?.email ?? 'none'}</p>
      <p data-testid="notice">{auth.sessionNotice?.message ?? 'none'}</p>
      <p data-testid="challenge">{auth.twoFactorChallenge ? 'active' : 'none'}</p>
      <button
        type="button"
        onClick={() => void auth.login({ email: 'jan@example.com', password: 'secret' })}
      >
        Login
      </button>
      <button type="button" onClick={() => void auth.verifyTwoFactor({ code: '012345' })}>
        Verify2FA
      </button>
      <button type="button" onClick={() => void auth.logout()}>
        Logout
      </button>
      <button type="button" onClick={() => auth.suspendSessionForPostAction()}>
        Suspend
      </button>
      <button
        type="button"
        onClick={() => auth.clearLocalSession({ kind: 'info', message: 'Wyczyszczono.' })}
      >
        ClearLocal
      </button>
    </div>
  );
}

afterEach(() => {
  resetApiAuth();
  vi.restoreAllMocks();
  window.localStorage.clear();
  window.sessionStorage.clear();
  FakeBroadcastChannel.instances.clear();

  Object.defineProperty(globalThis, 'BroadcastChannel', {
    writable: true,
    configurable: true,
    value: originalBroadcastChannel,
  });

  if (originalLocksDescriptor) {
    Object.defineProperty(navigator, 'locks', originalLocksDescriptor);
  } else {
    Object.defineProperty(navigator, 'locks', {
      writable: true,
      configurable: true,
      value: undefined,
    });
  }
});

describe('AuthProvider session management', () => {
  it('restores session via refresh -> me on mount without touching Web Storage', async () => {
    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            access_token: 'boot-jwt',
            token_type: 'Bearer',
            expires_in: 900,
            session_expires_at: '2026-12-18T12:00:00Z',
          },
        }),
      )
      .mockResolvedValueOnce(jsonResponse({ data: { user: SAMPLE_USER } }));

    render(
      <AuthProvider>
        <AuthConsumer />
      </AuthProvider>,
    );

    expect(screen.getByTestId('status')).toHaveTextContent('initializing');

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('authenticated');
    });

    expect(screen.getByTestId('user')).toHaveTextContent('jan@example.com');
    expect(screen.getByTestId('notice')).toHaveTextContent('none');
    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(window.localStorage.length).toBe(0);
    expect(window.sessionStorage.length).toBe(0);
  });

  it('transitions quietly to unauthenticated when bootstrap refresh returns 401', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      jsonResponse({ error: { code: 'invalid_refresh_token', message: 'Missing cookie' } }, 401),
    );

    render(
      <AuthProvider>
        <AuthConsumer />
      </AuthProvider>,
    );

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated');
    });

    expect(screen.getByTestId('notice')).toHaveTextContent('none');
  });

  it('remains resilient to React StrictMode double-mount and sends only one bootstrap refresh', async () => {
    const refreshDeferred = createDeferred<Response>();

    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockReturnValueOnce(refreshDeferred.promise)
      .mockResolvedValueOnce(jsonResponse({ data: { user: SAMPLE_USER } }));

    render(
      <StrictMode>
        <AuthProvider>
          <AuthConsumer />
        </AuthProvider>
      </StrictMode>,
    );

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    refreshDeferred.resolve(
      jsonResponse({
        data: {
          access_token: 'strictmode-jwt',
          token_type: 'Bearer',
          expires_in: 900,
          session_expires_at: '2026-12-18T12:00:00Z',
        },
      }),
    );

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('authenticated');
    });

    expect(fetchMock).toHaveBeenCalledTimes(2);
  });

  it('handles direct login, two-factor login and logout (including network failure during logout)', async () => {
    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'invalid_refresh_token', message: 'No session' } }, 401),
      )
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            two_factor_required: true,
            challenge_token: 'chal-1',
            expires_in: 300,
          },
        }),
      )
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            two_factor_required: false,
            access_token: 'jwt-after-2fa',
            token_type: 'Bearer',
            expires_in: 900,
            user: { ...SAMPLE_USER, two_factor_enabled: true },
          },
        }),
      )
      .mockRejectedValueOnce(new TypeError('Failed to fetch'));

    render(
      <AuthProvider>
        <AuthConsumer />
      </AuthProvider>,
    );

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated');
    });

    fireEvent.click(screen.getByRole('button', { name: 'Login' }));

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('two_factor_required');
    });
    expect(screen.getByTestId('challenge')).toHaveTextContent('active');

    fireEvent.click(screen.getByRole('button', { name: 'Verify2FA' }));

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('authenticated');
    });
    expect(screen.getByTestId('challenge')).toHaveTextContent('none');

    // Logout fails due to network error -> local state must still be cleared with a warning notice.
    fireEvent.click(screen.getByRole('button', { name: 'Logout' }));

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated');
    });
    expect(screen.getByTestId('notice')).toHaveTextContent(
      'Wylogowano lokalnie, ale nie udało się potwierdzić zakończenia sesji na serwerze.',
    );
  });

  it('deduplicates concurrent refreshes in a single tab (single-flight)', async () => {
    const refreshDeferred = createDeferred<Response>();

    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      // Bootstrap: refresh -> me
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            access_token: 'expired-jwt',
            token_type: 'Bearer',
            expires_in: 900,
            session_expires_at: '2026-12-18T12:00:00Z',
          },
        }),
      )
      .mockResolvedValueOnce(jsonResponse({ data: { user: SAMPLE_USER } }))
      // Two parallel protected calls get 401 token_expired
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'token_expired', message: 'Expired' } }, 401),
      )
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'token_expired', message: 'Expired' } }, 401),
      )
      // Only ONE refresh request should happen
      .mockReturnValueOnce(refreshDeferred.promise)
      // Both retried protected calls succeed with the rotated token
      .mockResolvedValueOnce(jsonResponse({ data: { id: 'task-a', status: 'queued' } }, 202))
      .mockResolvedValueOnce(jsonResponse({ data: { user: SAMPLE_USER } }));

    render(
      <AuthProvider>
        <AuthConsumer />
      </AuthProvider>,
    );

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('authenticated');
    });

    const p1 = createTask('msg-1');
    const p2 = getCurrentUser();

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledTimes(5);
    });

    refreshDeferred.resolve(
      jsonResponse({
        data: {
          access_token: 'rotated-jwt',
          token_type: 'Bearer',
          expires_in: 900,
          session_expires_at: '2026-12-18T12:00:00Z',
        },
      }),
    );

    const [r1, r2] = await Promise.all([p1, p2]);

    expect(r1.ok).toBe(true);
    expect(r2.ok).toBe(true);

    const refreshCalls = fetchMock.mock.calls.filter(([url]) =>
      String(url).endsWith('/auth/refresh'),
    );
    // 1 for bootstrap + 1 shared single-flight refresh = 2 total
    expect(refreshCalls).toHaveLength(2);
  });

  it('coordinates refreshes and logout across browser tabs via Web Locks and BroadcastChannel', async () => {
    installFakeBroadcastChannel();
    const locksRequestMock = installFakeWebLocks();

    const firstTabRefreshDeferred = createDeferred<Response>();

    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      // Tab A acquires lock and refreshes once
      .mockReturnValueOnce(firstTabRefreshDeferred.promise)
      // Tab A and Tab B both fetch /auth/me using the shared fresh token
      .mockResolvedValueOnce(jsonResponse({ data: { user: SAMPLE_USER } }))
      .mockResolvedValueOnce(jsonResponse({ data: { user: SAMPLE_USER } }))
      // Tab A logs out
      .mockResolvedValueOnce(jsonResponse({ data: { success: true } }));

    render(
      <>
        <AuthProvider>
          <div data-testid="tab-a">
            <AuthConsumer />
          </div>
        </AuthProvider>
        <AuthProvider>
          <div data-testid="tab-b">
            <AuthConsumer />
          </div>
        </AuthProvider>
      </>,
    );

    await waitFor(() => {
      expect(locksRequestMock).toHaveBeenCalledWith(AUTH_REFRESH_LOCK, expect.any(Function));
    });

    firstTabRefreshDeferred.resolve(
      jsonResponse({
        data: {
          access_token: 'shared-tab-jwt',
          token_type: 'Bearer',
          expires_in: 900,
          session_expires_at: '2026-12-18T12:00:00Z',
        },
      }),
    );

    await waitFor(() => {
      const statuses = screen.getAllByTestId('status');
      expect(statuses[0]).toHaveTextContent('authenticated');
      expect(statuses[1]).toHaveTextContent('authenticated');
    });

    // Only ONE /auth/refresh request was made across BOTH tabs!
    const refreshCalls = fetchMock.mock.calls.filter(([url]) =>
      String(url).endsWith('/auth/refresh'),
    );
    expect(refreshCalls).toHaveLength(1);

    // Logout in Tab A propagates to Tab B via BroadcastChannel
    const logoutButtons = screen.getAllByRole('button', { name: 'Logout' });
    fireEvent.click(logoutButtons[0]);

    await waitFor(() => {
      const statuses = screen.getAllByTestId('status');
      expect(statuses[0]).toHaveTextContent('unauthenticated');
      expect(statuses[1]).toHaveTextContent('unauthenticated');
    });
  });

  it('ignores stale in-flight refresh responses after logout without letting refresh overwrite logout', async () => {
    const staleRefresh = createDeferred<Response>();

    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      // Initial bootstrap fails -> guest, then login succeeds
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'invalid_refresh_token', message: 'Guest' } }, 401),
      )
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            two_factor_required: false,
            access_token: 'initial-jwt',
            token_type: 'Bearer',
            expires_in: 900,
            user: SAMPLE_USER,
          },
        }),
      )
      // Protected call triggers refresh
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'token_expired', message: 'Expired' } }, 401),
      )
      .mockReturnValueOnce(staleRefresh.promise)
      // Logout runs strictly after the in-flight refresh finishes on the shared lock
      .mockResolvedValueOnce(jsonResponse({ data: { success: true } }));

    render(
      <AuthProvider>
        <AuthConsumer />
      </AuthProvider>,
    );

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated');
    });

    fireEvent.click(screen.getByRole('button', { name: 'Login' }));
    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('authenticated');
    });

    const pendingTaskCall = createTask('hello');

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledTimes(4);
    });

    // User initiates logout while refresh is still pending on the shared cookie lock
    fireEvent.click(screen.getByRole('button', { name: 'Logout' }));

    // Logout must wait for the in-flight refresh so the refresh response cannot overwrite the cleared cookie
    expect(fetchMock).toHaveBeenCalledTimes(4);

    // Now the stale refresh resolves — it must be discarded and NOT retry createTask
    await act(async () => {
      staleRefresh.resolve(
        jsonResponse({
          data: {
            access_token: 'zombie-jwt',
            token_type: 'Bearer',
            expires_in: 900,
            session_expires_at: '2026-12-18T12:00:00Z',
          },
        }),
      );
      const taskResult = await pendingTaskCall;
      expect(taskResult.ok).toBe(false);
      if (!taskResult.ok) {
        expect(taskResult.error.kind).toBe('request_aborted');
      }
    });

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated');
    });

    expect(screen.getByTestId('user')).toHaveTextContent('none');
    // 5 total calls: bootstrap refresh, login, task (401), stale refresh, logout — NO retry with zombie-jwt
    expect(fetchMock).toHaveBeenCalledTimes(5);
    expect(String((fetchMock.mock.calls[4] as [string])[0])).toMatch(/\/auth\/logout$/);
  });

  it('distinguishes revoked sessions from transient backend unavailability', async () => {
    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            access_token: 'active-jwt',
            token_type: 'Bearer',
            expires_in: 900,
            session_expires_at: '2026-12-18T12:00:00Z',
          },
        }),
      )
      .mockResolvedValueOnce(jsonResponse({ data: { user: SAMPLE_USER } }))
      // First protected call gets 401 token_expired, refresh fails with network error
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'token_expired', message: 'Expired' } }, 401),
      )
      .mockRejectedValueOnce(new TypeError('Failed to fetch'))
      // Second protected call gets 401 session_revoked
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'session_revoked', message: 'Revoked' } }, 401),
      );

    render(
      <AuthProvider>
        <AuthConsumer />
      </AuthProvider>,
    );

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('authenticated');
    });

    const transientResult = await getCurrentUser();
    expect(transientResult.ok).toBe(false);
    // Transient backend failure must NOT log the user out
    expect(screen.getByTestId('status')).toHaveTextContent('authenticated');

    const revokedResult = await getCurrentUser();
    expect(revokedResult.ok).toBe(false);
    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated');
    });
    expect(screen.getByTestId('notice')).toHaveTextContent(
      'Twoja sesja wygasła lub została unieważniona. Zaloguj się ponownie.',
    );
  });

  it('allows suspending the session so post-action views (e.g. 2FA recovery codes) remain mounted until cleared', async () => {
    installFakeBroadcastChannel();

    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            access_token: 'active-jwt',
            token_type: 'Bearer',
            expires_in: 900,
            session_expires_at: '2026-12-18T12:00:00Z',
          },
        }),
      )
      .mockResolvedValueOnce(jsonResponse({ data: { user: SAMPLE_USER } }));

    const peer = new FakeBroadcastChannel(AUTH_BROADCAST_CHANNEL);
    const peerMessages: unknown[] = [];
    peer.addEventListener('message', (event) => peerMessages.push(event.data));

    render(
      <AuthProvider>
        <AuthConsumer />
      </AuthProvider>,
    );

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('authenticated');
    });

    fireEvent.click(screen.getByRole('button', { name: 'Suspend' }));

    // Current tab stays mounted as authenticated while other tabs receive invalidation
    expect(screen.getByTestId('status')).toHaveTextContent('authenticated');
    expect(peerMessages).toEqual(
      expect.arrayContaining([
        expect.objectContaining({ type: 'logged_out', reason: 'session_invalidated' }),
      ]),
    );

    fireEvent.click(screen.getByRole('button', { name: 'ClearLocal' }));

    expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated');
    expect(screen.getByTestId('notice')).toHaveTextContent('Wyczyszczono.');
  });
});

const USER_B: AuthUser = {
  id: 22,
  name: 'Karolina Wiśniewska',
  email: 'karolina@example.com',
  role: 'user',
  two_factor_enabled: false,
};

describe('AuthCoordinator session isolation and cross-tab safety regressions', () => {
  it('isolates re-login of the same user into a new session epoch and never inherits old refresh', async () => {
    const coordinator = createAuthCoordinator();
    const userTaskRequest = createDeferred<Response>();

    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      // Login #1 for Jan
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            two_factor_required: false,
            access_token: 'jan-session-1-jwt',
            token_type: 'Bearer',
            expires_in: 900,
            user: SAMPLE_USER,
          },
        }),
      )
      // Protected call started in session #1 (delayed)
      .mockReturnValueOnce(userTaskRequest.promise)
      // Logout from session #1
      .mockResolvedValueOnce(jsonResponse({ data: { success: true } }))
      // Login #2 for the SAME user Jan
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            two_factor_required: false,
            access_token: 'jan-session-2-jwt',
            token_type: 'Bearer',
            expires_in: 900,
            user: SAMPLE_USER,
          },
        }),
      );

    render(
      <AuthProvider coordinator={coordinator}>
        <AuthConsumer />
      </AuthProvider>,
    );

    // Complete login #1 directly without bootstrap
    coordinator.clearLocalSession(null, false);
    const firstLogin = await coordinator.login({ email: 'jan@example.com', password: 'secret' });
    expect(firstLogin.ok).toBe(true);
    const epoch1 = coordinator.getState().sessionEpoch;

    const staleCall = createTask('zadanie z pierwszej sesji Jana');
    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledTimes(2);
    });

    await coordinator.logout();
    const secondLogin = await coordinator.login({ email: 'jan@example.com', password: 'secret' });
    expect(secondLogin.ok).toBe(true);
    const epoch2 = coordinator.getState().sessionEpoch;

    expect(epoch2).toBeGreaterThan(epoch1);

    // Delayed 401 from session #1 must NOT reuse jan-session-2-jwt
    userTaskRequest.resolve(
      jsonResponse({ error: { code: 'token_expired', message: 'Expired' } }, 401),
    );
    const staleResult = await staleCall;

    expect(staleResult.ok).toBe(false);
    if (!staleResult.ok) {
      expect(staleResult.error.kind).toBe('request_aborted');
    }
    expect(fetchMock).toHaveBeenCalledTimes(4);
  });

  it('ignores delayed session_refreshed, logged_out and session_established messages from previous sessions', async () => {
    installFakeBroadcastChannel();

    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'invalid_refresh_token', message: 'Guest' } }, 401),
      )
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            two_factor_required: false,
            access_token: 'user-b-current-jwt',
            token_type: 'Bearer',
            expires_in: 900,
            session_expires_at: '2026-12-18T12:00:00Z',
            user: USER_B,
          },
        }),
      )
      .mockResolvedValueOnce(jsonResponse({ data: { user: USER_B } }));

    const coordinator = createAuthCoordinator();
    render(
      <AuthProvider coordinator={coordinator}>
        <AuthConsumer />
      </AuthProvider>,
    );

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated');
    });

    await act(async () => {
      await coordinator.login({ email: 'karolina@example.com', password: 'secret' });
    });

    await waitFor(() => {
      expect(screen.getByTestId('user')).toHaveTextContent('karolina@example.com');
    });

    const peer = new FakeBroadcastChannel(AUTH_BROADCAST_CHANNEL);

    // Delayed broadcast from an older session ("old-session-a")
    act(() => {
      peer.postMessage({
        type: 'session_refreshed',
        tabId: 'other-tab',
        sessionId: 'old-session-a',
        accessToken: 'stale-user-a-jwt',
        sessionExpiresAt: '2026-12-18T10:00:00Z',
        refreshedAt: Date.now() - 10_000,
        emittedAt: Date.now() - 10_000,
      });
      peer.postMessage({
        type: 'logged_out',
        tabId: 'other-tab',
        sessionId: 'old-session-a',
        reason: 'session_invalidated',
        emittedAt: Date.now() - 5_000,
      });
      peer.postMessage({
        type: 'session_established',
        tabId: 'other-tab',
        sessionId: 'old-session-a',
        accessToken: 'stale-user-a-jwt',
        sessionExpiresAt: null,
        user: SAMPLE_USER,
        emittedAt: Date.now() - 20_000,
      });
    });

    // User B remains authenticated with User B's JWT
    expect(screen.getByTestId('status')).toHaveTextContent('authenticated');
    expect(screen.getByTestId('user')).toHaveTextContent('karolina@example.com');

    await getCurrentUser();
    const lastCall = fetchMock.mock.calls[fetchMock.mock.calls.length - 1] as [string, RequestInit];
    expect(lastCall[1].headers).toMatchObject({
      Authorization: 'Bearer user-b-current-jwt',
    });
  });

  it('fails closed when Web Locks API is unavailable without sending uncoordinated refresh', async () => {
    Object.defineProperty(navigator, 'locks', {
      writable: true,
      configurable: true,
      value: undefined,
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch');

    render(
      <AuthProvider>
        <AuthConsumer />
      </AuthProvider>,
    );

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated');
    });

    expect(fetchMock).not.toHaveBeenCalled();
    expect(screen.getByTestId('notice')).toHaveTextContent('Web Locks API');
    expect(screen.getByTestId('notice')).not.toHaveTextContent('ponowne użycie');
  });

  it('returns a controlled error without unhandled rejection when Web Locks acquisition fails', async () => {
    Object.defineProperty(navigator, 'locks', {
      writable: true,
      configurable: true,
      value: {
        request: vi.fn().mockRejectedValue(new DOMException('Lock denied', 'SecurityError')),
      },
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch');

    render(
      <AuthProvider>
        <AuthConsumer />
      </AuthProvider>,
    );

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated');
    });

    expect(fetchMock).not.toHaveBeenCalled();
    expect(screen.getByTestId('notice')).toHaveTextContent('Nie udało się skoordynować');
  });

  it('operates safely when BroadcastChannel is unavailable or throws on construction/postMessage', async () => {
    Object.defineProperty(globalThis, 'BroadcastChannel', {
      writable: true,
      configurable: true,
      value: class BrokenBroadcastChannel {
        constructor() {
          throw new Error('BroadcastChannel blocked');
        }
      },
    });

    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            access_token: 'no-bc-jwt',
            token_type: 'Bearer',
            expires_in: 900,
            session_expires_at: '2026-12-18T12:00:00Z',
          },
        }),
      )
      .mockResolvedValueOnce(jsonResponse({ data: { user: SAMPLE_USER } }))
      .mockResolvedValueOnce(jsonResponse({ data: { success: true } }));

    render(
      <AuthProvider>
        <AuthConsumer />
      </AuthProvider>,
    );

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('authenticated');
    });

    fireEvent.click(screen.getByRole('button', { name: 'Logout' }));
    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated');
    });
  });

  it('releases the cross-tab lock properly when a refresh task throws and allows subsequent refreshes', async () => {
    await expect(
      withCrossTabRefreshLock(AUTH_REFRESH_LOCK, async () => {
        throw new Error('Simulated refresh crash');
      }),
    ).rejects.toThrow('Simulated refresh crash');

    const followUp = await withCrossTabRefreshLock(AUTH_REFRESH_LOCK, async () => 'recovered');
    expect(followUp).toEqual({ ok: true, value: 'recovered' });
  });

  it('aborts a queued refresh when session changes while waiting for the cross-tab lock', async () => {
    installFakeBroadcastChannel();
    const lockBlocker = createDeferred<void>();
    const lockEntered = createDeferred<void>();

    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'invalid_refresh_token', message: 'Guest' } }, 401),
      )
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            two_factor_required: false,
            access_token: 'user-a-jwt',
            token_type: 'Bearer',
            expires_in: 900,
            user: SAMPLE_USER,
          },
        }),
      );

    const coordinator = createAuthCoordinator();
    render(
      <AuthProvider coordinator={coordinator}>
        <AuthConsumer />
      </AuthProvider>,
    );

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated');
    });

    await act(async () => {
      await coordinator.login({ email: 'jan@example.com', password: 'secret' });
    });

    // Hold the cross-tab refresh lock externally (simulating another tab busy refreshing)
    const holder = withCrossTabRefreshLock(AUTH_REFRESH_LOCK, async () => {
      lockEntered.resolve();
      await lockBlocker.promise;
    });
    await lockEntered.promise;

    const epochBefore = coordinator.getState().sessionEpoch;
    const queuedRefresh = coordinator.refreshAccessToken('user-a-jwt', epochBefore);

    // While waiting on the lock, another tab establishes a brand new session for User B
    const peer = new FakeBroadcastChannel(AUTH_BROADCAST_CHANNEL);
    act(() => {
      peer.postMessage({
        type: 'session_established',
        tabId: 'other-tab',
        sessionId: 'new-session-b',
        accessToken: 'user-b-jwt',
        sessionExpiresAt: '2026-12-18T12:00:00Z',
        user: USER_B,
        emittedAt: Date.now() + 1_000,
      });
    });

    // Release the lock — the stale queued refresh must abort without calling /auth/refresh or returning user-b-jwt
    lockBlocker.resolve();
    await holder;

    const refreshResult = await queuedRefresh;
    expect(refreshResult.ok).toBe(false);
    if (!refreshResult.ok) {
      expect(refreshResult.error.kind).toBe('request_aborted');
    }
    // Only bootstrap refresh + login occurred; NO extra /auth/refresh was sent
    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(screen.getByTestId('user')).toHaveTextContent('karolina@example.com');
  });
});

function makeJwtWithSid(sid: string, sub = 11): string {
  const encodeBase64Url = (obj: Record<string, unknown>) =>
    btoa(JSON.stringify(obj)).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

  return `${encodeBase64Url({ alg: 'HS256', typ: 'JWT' })}.${encodeBase64Url({ sub, sid })}.sig`;
}

class AsyncControllableBroadcastChannel {
  static instances = new Map<string, Set<AsyncControllableBroadcastChannel>>();
  static pendingDeliveries: Array<() => void> = [];

  readonly name: string;
  private readonly listeners = new Set<(event: MessageEvent) => void>();

  constructor(name: string) {
    this.name = name;
    const group = AsyncControllableBroadcastChannel.instances.get(name) ?? new Set();
    group.add(this);
    AsyncControllableBroadcastChannel.instances.set(name, group);
  }

  addEventListener(_type: string, listener: (event: MessageEvent) => void) {
    this.listeners.add(listener);
  }

  removeEventListener(_type: string, listener: (event: MessageEvent) => void) {
    this.listeners.delete(listener);
  }

  postMessage(data: unknown) {
    const group = AsyncControllableBroadcastChannel.instances.get(this.name);
    if (!group) {
      return;
    }

    const targets = Array.from(group).filter((peer) => peer !== this);
    AsyncControllableBroadcastChannel.pendingDeliveries.push(() => {
      targets.forEach((peer) => {
        const event = new MessageEvent('message', { data });
        peer.listeners.forEach((listener) => listener(event));
      });
    });
  }

  static flushAll() {
    while (AsyncControllableBroadcastChannel.pendingDeliveries.length > 0) {
      const next = AsyncControllableBroadcastChannel.pendingDeliveries.shift();
      next?.();
    }
  }

  close() {
    AsyncControllableBroadcastChannel.instances.get(this.name)?.delete(this);
    this.listeners.clear();
  }
}

function installAsyncBroadcastChannel() {
  AsyncControllableBroadcastChannel.instances.clear();
  AsyncControllableBroadcastChannel.pendingDeliveries = [];
  Object.defineProperty(globalThis, 'BroadcastChannel', {
    writable: true,
    configurable: true,
    value: AsyncControllableBroadcastChannel,
  });
}

describe('AuthCoordinator cross-tab sid correlation and logout concurrency regressions', () => {
  it('correlates a later-opened tab to the same backend session via JWT sid and propagates logout from the later tab', async () => {
    installAsyncBroadcastChannel();

    const jwtLoginTabA = makeJwtWithSid('backend-sess-1', SAMPLE_USER.id);
    const jwtBootstrapTabB = makeJwtWithSid('backend-sess-1', SAMPLE_USER.id);

    vi.spyOn(globalThis, 'fetch')
      // Tab A bootstrap -> guest, then login with sid='backend-sess-1'
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'invalid_refresh_token', message: 'Guest' } }, 401),
      )
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            two_factor_required: false,
            access_token: jwtLoginTabA,
            token_type: 'Bearer',
            expires_in: 900,
            session_expires_at: '2026-12-18T12:00:00Z',
            user: SAMPLE_USER,
          },
        }),
      )
      // Tab B opens AFTER Tab A logged in -> bootstrap refresh returns a new JWT with the SAME sid
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            access_token: jwtBootstrapTabB,
            token_type: 'Bearer',
            expires_in: 900,
            session_expires_at: '2026-12-18T12:05:00Z',
          },
        }),
      )
      .mockResolvedValueOnce(jsonResponse({ data: { user: SAMPLE_USER } }))
      // Tab B logs out
      .mockResolvedValueOnce(jsonResponse({ data: { success: true } }));

    const coordinatorA = createAuthCoordinator();
    const coordinatorB = createAuthCoordinator();

    const tabAView = render(
      <AuthProvider coordinator={coordinatorA}>
        <div data-testid="late-tab-a">
          <AuthConsumer />
        </div>
      </AuthProvider>,
    );

    await waitFor(() => {
      expect(tabAView.getByTestId('status')).toHaveTextContent('unauthenticated');
    });

    await act(async () => {
      await coordinatorA.login({ email: 'jan@example.com', password: 'secret' });
      AsyncControllableBroadcastChannel.flushAll();
    });

    expect(tabAView.getByTestId('status')).toHaveTextContent('authenticated');

    // Open Tab B strictly AFTER Tab A already logged in
    const tabBView = render(
      <AuthProvider coordinator={coordinatorB}>
        <div data-testid="late-tab-b">
          <AuthConsumer />
        </div>
      </AuthProvider>,
    );

    await waitFor(() => {
      expect(tabBView.getAllByTestId('status')[1]).toHaveTextContent('authenticated');
    });

    // Deliver Tab B's session_refreshed broadcast — Tab A must adopt the rotated JWT for the same sid
    act(() => {
      AsyncControllableBroadcastChannel.flushAll();
    });
    expect(coordinatorA.createApiAdapter().getAccessToken()).toBe(jwtBootstrapTabB);

    // Logout from the later-opened Tab B must propagate and log out Tab A as well
    await act(async () => {
      await coordinatorB.logout();
      AsyncControllableBroadcastChannel.flushAll();
    });

    expect(coordinatorB.getState().status).toBe('unauthenticated');
    expect(coordinatorA.getState().status).toBe('unauthenticated');
    expect(tabAView.getAllByTestId('status')[0]).toHaveTextContent('unauthenticated');
  });

  it('rejects a refresh response whose JWT sid belongs to a different session without retrying the old request', async () => {
    const jwtUserA = makeJwtWithSid('backend-sess-user-a', SAMPLE_USER.id);
    const jwtUserB = makeJwtWithSid('backend-sess-user-b', USER_B.id);

    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'invalid_refresh_token', message: 'Guest' } }, 401),
      )
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            two_factor_required: false,
            access_token: jwtUserA,
            token_type: 'Bearer',
            expires_in: 900,
            user: SAMPLE_USER,
          },
        }),
      )
      // User A's protected call gets 401 token_expired
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'token_expired', message: 'Expired' } }, 401),
      )
      // Refresh returns a JWT belonging to User B's session (different sid)
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            access_token: jwtUserB,
            token_type: 'Bearer',
            expires_in: 900,
            session_expires_at: '2026-12-18T12:30:00Z',
          },
        }),
      );

    const coordinator = createAuthCoordinator();
    render(
      <AuthProvider coordinator={coordinator}>
        <AuthConsumer />
      </AuthProvider>,
    );

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated');
    });

    await act(async () => {
      await coordinator.login({ email: 'jan@example.com', password: 'secret' });
    });

    const epochBefore = coordinator.getState().sessionEpoch;
    const taskResult = await createTask('zadanie użytkownika A');

    expect(taskResult.ok).toBe(false);
    if (!taskResult.ok) {
      expect(taskResult.error.kind).toBe('request_aborted');
    }

    // Must NOT retry /tasks with User B's JWT and must NOT leave User A authenticated with User B's JWT
    const taskCalls = fetchMock.mock.calls.filter(([url]) => String(url).endsWith('/tasks'));
    expect(taskCalls).toHaveLength(1);
    expect(coordinator.createApiAdapter().getAccessToken()).toBeNull();
    expect(coordinator.getState().sessionEpoch).toBeGreaterThan(epochBefore);

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated');
    });
  });

  it('aborts a queued logout without revoking a new session established while waiting on the lock', async () => {
    installAsyncBroadcastChannel();

    const lockEntered = createDeferred<void>();
    const lockRelease = createDeferred<void>();

    const jwtUserA = makeJwtWithSid('backend-sess-a', SAMPLE_USER.id);
    const jwtUserB = makeJwtWithSid('backend-sess-b', USER_B.id);

    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'invalid_refresh_token', message: 'Guest' } }, 401),
      )
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            two_factor_required: false,
            access_token: jwtUserA,
            token_type: 'Bearer',
            expires_in: 900,
            user: SAMPLE_USER,
          },
        }),
      );

    const coordinator = createAuthCoordinator();
    render(
      <AuthProvider coordinator={coordinator}>
        <AuthConsumer />
      </AuthProvider>,
    );

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated');
    });

    await act(async () => {
      await coordinator.login({ email: 'jan@example.com', password: 'secret' });
      AsyncControllableBroadcastChannel.flushAll();
    });

    // Simulate another tab holding AUTH_REFRESH_LOCK while logging in User B
    const otherTabLock = withCrossTabRefreshLock(AUTH_REFRESH_LOCK, async () => {
      lockEntered.resolve();
      await lockRelease.promise;
    });
    await lockEntered.promise;

    // Tab A initiates logout while the lock is held
    const pendingLogout = coordinator.logout();

    // Another tab broadcasts User B's new session asynchronously before releasing the lock
    const peer = new AsyncControllableBroadcastChannel(AUTH_BROADCAST_CHANNEL);
    peer.postMessage({
      type: 'session_established',
      tabId: 'tab-b',
      sessionId: 'backend-sess-b',
      accessToken: jwtUserB,
      sessionExpiresAt: '2026-12-18T12:00:00Z',
      user: USER_B,
      emittedAt: Date.now() + 1_000,
    });

    // Deliver the async BroadcastChannel message and release the lock
    await act(async () => {
      AsyncControllableBroadcastChannel.flushAll();
      lockRelease.resolve();
      await otherTabLock;
      const logoutOutcome = await pendingLogout;
      expect(logoutOutcome.ok).toBe(false);
      expect(logoutOutcome.error?.kind).toBe('request_aborted');
    });

    // POST /api/auth/logout must NOT have been sent and User B remains authenticated
    const logoutCalls = fetchMock.mock.calls.filter(([url]) =>
      String(url).endsWith('/auth/logout'),
    );
    expect(logoutCalls).toHaveLength(0);
    expect(screen.getByTestId('status')).toHaveTextContent('authenticated');
    expect(screen.getByTestId('user')).toHaveTextContent('karolina@example.com');
  });

  it('fails closed on Web Locks acquisition error during logout without sending an uncoordinated logout request', async () => {
    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'invalid_refresh_token', message: 'Guest' } }, 401),
      )
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            two_factor_required: false,
            access_token: makeJwtWithSid('backend-sess-lock-fail', SAMPLE_USER.id),
            token_type: 'Bearer',
            expires_in: 900,
            user: SAMPLE_USER,
          },
        }),
      );

    const coordinator = createAuthCoordinator();
    render(
      <AuthProvider coordinator={coordinator}>
        <AuthConsumer />
      </AuthProvider>,
    );

    await waitFor(() => {
      expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated');
    });

    await act(async () => {
      await coordinator.login({ email: 'jan@example.com', password: 'secret' });
    });

    // Break Web Locks acquisition right before logout
    Object.defineProperty(navigator, 'locks', {
      writable: true,
      configurable: true,
      value: {
        request: vi.fn().mockRejectedValue(new DOMException('Lock denied', 'SecurityError')),
      },
    });

    let outcome!: Awaited<ReturnType<typeof coordinator.logout>>;
    await act(async () => {
      outcome = await coordinator.logout();
    });

    expect(outcome.ok).toBe(false);
    expect(outcome.error?.kind).toBe('auth_coordination_error');

    const logoutCalls = fetchMock.mock.calls.filter(([url]) =>
      String(url).endsWith('/auth/logout'),
    );
    expect(logoutCalls).toHaveLength(0);
    expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated');
    expect(screen.getByTestId('notice')).toHaveTextContent(
      'Wylogowano lokalnie, ale nie udało się potwierdzić zakończenia sesji na serwerze.',
    );
  });
});
