import { afterEach, describe, expect, it, vi } from 'vitest';
import type { AuthUser } from '../types/api';
import {
  confirmTwoFactor,
  configureApiAuth,
  createTask,
  disableTwoFactor,
  getCurrentUser,
  loginAccount,
  logoutAccount,
  refreshSessionToken,
  regenerateRecoveryCodes,
  registerAccount,
  requestPasswordReset,
  resetApiAuth,
  resetPassword,
  setupTwoFactor,
  verifyTwoFactor,
} from './apiClient';

const SAMPLE_USER: AuthUser = {
  id: 7,
  name: 'Anna Nowak',
  email: 'anna@example.com',
  role: 'user',
  two_factor_enabled: false,
};

function jsonResponse(body: unknown, status = 200, headers: Record<string, string> = {}): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json', ...headers },
  });
}

afterEach(() => {
  resetApiAuth();
  vi.restoreAllMocks();
});

describe('apiClient authentication endpoints and headers', () => {
  it('sends CSRF header, JSON body and include credentials for login and parses both union branches', async () => {
    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            two_factor_required: false,
            access_token: 'jwt-access-1',
            token_type: 'Bearer',
            expires_in: 900,
            session_expires_at: '2026-12-18T12:00:00Z',
            user: SAMPLE_USER,
          },
        }),
      )
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            two_factor_required: true,
            challenge_token: 'challenge-abc',
            expires_in: 300,
          },
        }),
      );

    const direct = await loginAccount({ email: 'anna@example.com', password: 'secret' });
    expect(direct.ok).toBe(true);
    if (direct.ok) {
      expect(direct.data.two_factor_required).toBe(false);
      if (!direct.data.two_factor_required) {
        expect(direct.data.access_token).toBe('jwt-access-1');
        expect(direct.data.user.email).toBe('anna@example.com');
      }
    }

    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];
    expect(url).toMatch(/\/auth\/login$/);
    expect(init.method).toBe('POST');
    expect(init.credentials).toBe('include');
    expect(init.headers).toMatchObject({
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-MealMind-CSRF': '1',
    });

    const twoFactor = await loginAccount({ email: 'anna@example.com', password: 'secret' });
    expect(twoFactor.ok).toBe(true);
    if (twoFactor.ok) {
      expect(twoFactor.data.two_factor_required).toBe(true);
      if (twoFactor.data.two_factor_required) {
        expect(twoFactor.data.challenge_token).toBe('challenge-abc');
        expect(twoFactor.data.expires_in).toBe(300);
      }
    }
  });

  it('sends empty JSON object, CSRF header and include credentials on refresh and logout', async () => {
    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            access_token: 'jwt-refreshed',
            token_type: 'Bearer',
            expires_in: 900,
            session_expires_at: '2026-12-18T12:00:00Z',
          },
        }),
      )
      .mockResolvedValueOnce(jsonResponse({ data: { success: true } }));

    const refreshed = await refreshSessionToken();
    expect(refreshed.ok).toBe(true);

    const [refreshUrl, refreshInit] = fetchMock.mock.calls[0] as [string, RequestInit];
    expect(refreshUrl).toMatch(/\/auth\/refresh$/);
    expect(refreshInit.credentials).toBe('include');
    expect(refreshInit.body).toBe('{}');
    expect(refreshInit.headers).toMatchObject({
      'Content-Type': 'application/json',
      'X-MealMind-CSRF': '1',
    });

    const loggedOut = await logoutAccount();
    expect(loggedOut).toEqual({ ok: true, data: { success: true } });

    const [logoutUrl, logoutInit] = fetchMock.mock.calls[1] as [string, RequestInit];
    expect(logoutUrl).toMatch(/\/auth\/logout$/);
    expect(logoutInit.credentials).toBe('include');
    expect(logoutInit.body).toBe('{}');
    expect(logoutInit.headers).toMatchObject({
      'Content-Type': 'application/json',
      'X-MealMind-CSRF': '1',
    });
  });

  it('supports register, forgot-password, reset-password and 2FA endpoints including DELETE with JSON body', async () => {
    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(jsonResponse({ data: { user: SAMPLE_USER } }, 201))
      .mockResolvedValueOnce(jsonResponse({ data: { success: true } }))
      .mockResolvedValueOnce(jsonResponse({ data: { success: true } }))
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            secret: 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',
            otpauth_uri: 'otpauth://totp/MealMind%3Aanna%40example.com?secret=JBSWY3DP',
            expires_at: '2026-12-11T15:10:00Z',
          },
        }),
      )
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            recovery_codes: ['AAAAA-BBBBB-CCCCC-DDDDD-EEEEEE'],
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
      .mockResolvedValueOnce(
        jsonResponse({
          data: {
            recovery_codes: ['FFFFF-GGGGG-HHHHH-IIIII-JJJJJJ'],
          },
        }),
      )
      .mockResolvedValueOnce(jsonResponse({ data: { success: true } }));

    configureApiAuth({
      getAccessToken: () => 'bearer-token-123',
      refreshAccessToken: vi.fn(),
    });

    const reg = await registerAccount({
      name: 'Anna Nowak',
      email: 'anna@example.com',
      password: 'very-long-passphrase-123',
      password_confirmation: 'very-long-passphrase-123',
    });
    expect(reg.ok).toBe(true);

    const forgot = await requestPasswordReset({ email: 'anna@example.com' });
    expect(forgot).toEqual({ ok: true, data: { success: true } });

    const reset = await resetPassword({
      email: 'anna@example.com',
      token: 'a'.repeat(64),
      password: 'new-very-long-passphrase-456',
      password_confirmation: 'new-very-long-passphrase-456',
    });
    expect(reset).toEqual({ ok: true, data: { success: true } });

    const setup = await setupTwoFactor({ current_password: 'current-password' });
    expect(setup.ok).toBe(true);
    expect((fetchMock.mock.calls[3] as [string, RequestInit])[1].headers).toMatchObject({
      Authorization: 'Bearer bearer-token-123',
    });

    const confirmed = await confirmTwoFactor({ code: '012345' });
    expect(confirmed.ok).toBe(true);

    const verified = await verifyTwoFactor({
      challenge_token: 'challenge-xyz',
      recovery_code: 'AAAAA-BBBBB-CCCCC-DDDDD-EEEEEE',
    });
    expect(verified.ok).toBe(true);
    const [, verifyInit] = fetchMock.mock.calls[5] as [string, RequestInit];
    expect(verifyInit.credentials).toBe('include');
    expect(verifyInit.headers).toMatchObject({ 'X-MealMind-CSRF': '1' });
    expect(JSON.parse(String(verifyInit.body))).toEqual({
      challenge_token: 'challenge-xyz',
      recovery_code: 'AAAAA-BBBBB-CCCCC-DDDDD-EEEEEE',
    });

    const regenerated = await regenerateRecoveryCodes({
      current_password: 'current-password',
      code: '012345',
    });
    expect(regenerated.ok).toBe(true);

    const disabled = await disableTwoFactor({
      current_password: 'current-password',
      recovery_code: 'FFFFF-GGGGG-HHHHH-IIIII-JJJJJJ',
    });
    expect(disabled).toEqual({ ok: true, data: { success: true } });

    const [deleteUrl, deleteInit] = fetchMock.mock.calls[7] as [string, RequestInit];
    expect(deleteUrl).toMatch(/\/auth\/2fa$/);
    expect(deleteInit.method).toBe('DELETE');
    expect(deleteInit.headers).toMatchObject({
      Accept: 'application/json',
      'Content-Type': 'application/json',
      Authorization: 'Bearer bearer-token-123',
    });
    expect(JSON.parse(String(deleteInit.body))).toEqual({
      current_password: 'current-password',
      recovery_code: 'FFFFF-GGGGG-HHHHH-IIIII-JJJJJJ',
    });
  });

  it('rejects malformed auth payload shapes as invalid_response', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      jsonResponse({
        data: {
          two_factor_required: false,
          access_token: 'jwt-1',
          token_type: 'Bearer',
          expires_in: 900,
          user: { id: 'not-a-number', name: 'Bad' },
        },
      }),
    );

    const result = await loginAccount({ email: 'anna@example.com', password: 'secret' });
    expect(result.ok).toBe(false);
    if (!result.ok) {
      expect(result.error.kind).toBe('invalid_response');
    }
  });

  it('reads Retry-After (seconds and HTTP-date) and WWW-Authenticate headers from error responses', async () => {
    const futureDate = new Date(Date.now() + 45_000).toUTCString();

    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'too_many_requests', message: 'Slow down' } }, 429, {
          'Retry-After': '37',
        }),
      )
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'too_many_requests', message: 'Slow down' } }, 429, {
          'Retry-After': futureDate,
        }),
      )
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'token_expired', message: 'Expired' } }, 401, {
          'WWW-Authenticate': 'Bearer error="invalid_token"',
        }),
      );

    const first = await requestPasswordReset({ email: 'anna@example.com' });
    expect(first.ok).toBe(false);
    if (!first.ok) {
      expect(first.error.status).toBe(429);
      expect(first.error.code).toBe('too_many_requests');
      expect(first.error.retryAfterSeconds).toBe(37);
    }

    const second = await requestPasswordReset({ email: 'anna@example.com' });
    expect(second.ok).toBe(false);
    if (!second.ok) {
      expect(second.error.retryAfterSeconds).toBeGreaterThanOrEqual(40);
      expect(second.error.retryAfterSeconds).toBeLessThanOrEqual(46);
    }

    const third = await getCurrentUser({ retryOnAuthError: false });
    expect(third.ok).toBe(false);
    if (!third.ok) {
      expect(third.error.status).toBe(401);
      expect(third.error.wwwAuthenticate).toBe('Bearer error="invalid_token"');
    }
  });
});

describe('apiClient controlled bearer refresh and retry', () => {
  it('refreshes once and retries protected request on 401 token_expired', async () => {
    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'token_expired', message: 'Expired' } }, 401, {
          'WWW-Authenticate': 'Bearer error="invalid_token"',
        }),
      )
      .mockResolvedValueOnce(jsonResponse({ data: { id: 'task-1', status: 'queued' } }, 202));

    const refreshAccessToken = vi.fn().mockResolvedValue({
      ok: true,
      accessToken: 'fresh-jwt',
    });
    const onSessionInvalidated = vi.fn();

    configureApiAuth({
      getAccessToken: () => 'stale-jwt',
      refreshAccessToken,
      onSessionInvalidated,
    });

    const result = await createTask('hello');

    expect(result).toEqual({ ok: true, data: { id: 'task-1', status: 'queued' } });
    expect(refreshAccessToken).toHaveBeenCalledTimes(1);
    expect(refreshAccessToken).toHaveBeenCalledWith('stale-jwt');
    expect(onSessionInvalidated).not.toHaveBeenCalled();

    expect((fetchMock.mock.calls[0] as [string, RequestInit])[1].headers).toMatchObject({
      Authorization: 'Bearer stale-jwt',
    });
    expect((fetchMock.mock.calls[1] as [string, RequestInit])[1].headers).toMatchObject({
      Authorization: 'Bearer fresh-jwt',
    });
  });

  it('does NOT trigger refresh on 401 invalid_credentials or invalid_two_factor_code', async () => {
    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'invalid_credentials', message: 'Wrong password' } }, 401),
      )
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'invalid_two_factor_code', message: 'Wrong code' } }, 401),
      );

    const refreshAccessToken = vi.fn();
    const onSessionInvalidated = vi.fn();

    configureApiAuth({
      getAccessToken: () => 'valid-jwt',
      refreshAccessToken,
      onSessionInvalidated,
    });

    const setupResult = await setupTwoFactor({ current_password: 'wrong' });
    expect(setupResult.ok).toBe(false);
    if (!setupResult.ok) {
      expect(setupResult.error.code).toBe('invalid_credentials');
    }

    const confirmResult = await confirmTwoFactor({ code: '000000' });
    expect(confirmResult.ok).toBe(false);
    if (!confirmResult.ok) {
      expect(confirmResult.error.code).toBe('invalid_two_factor_code');
    }

    expect(refreshAccessToken).not.toHaveBeenCalled();
    expect(onSessionInvalidated).not.toHaveBeenCalled();
  });

  it('invalidates session immediately on 401 session_revoked without calling refresh', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      jsonResponse({ error: { code: 'session_revoked', message: 'Revoked' } }, 401),
    );

    const refreshAccessToken = vi.fn();
    const onSessionInvalidated = vi.fn();

    configureApiAuth({
      getAccessToken: () => 'revoked-jwt',
      refreshAccessToken,
      onSessionInvalidated,
    });

    const result = await getCurrentUser();

    expect(result.ok).toBe(false);
    expect(refreshAccessToken).not.toHaveBeenCalled();
    expect(onSessionInvalidated).toHaveBeenCalledTimes(1);
  });

  it('never retries more than once when the retried request still returns 401', async () => {
    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'token_expired', message: 'Expired' } }, 401),
      )
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'invalid_token', message: 'Still invalid' } }, 401),
      );

    const refreshAccessToken = vi.fn().mockResolvedValue({
      ok: true,
      accessToken: 'still-bad-jwt',
    });
    const onSessionInvalidated = vi.fn();

    configureApiAuth({
      getAccessToken: () => 'old-jwt',
      refreshAccessToken,
      onSessionInvalidated,
    });

    const result = await getCurrentUser();

    expect(result.ok).toBe(false);
    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(refreshAccessToken).toHaveBeenCalledTimes(1);
    expect(onSessionInvalidated).toHaveBeenCalledTimes(1);
  });

  it('does not invalidate session when refresh fails due to transient network error', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      jsonResponse({ error: { code: 'token_expired', message: 'Expired' } }, 401),
    );

    const refreshAccessToken = vi.fn().mockResolvedValue({
      ok: false,
      sessionInvalidated: false,
      error: { kind: 'network_error', message: 'Backend unreachable' },
    });
    const onSessionInvalidated = vi.fn();

    configureApiAuth({
      getAccessToken: () => 'old-jwt',
      refreshAccessToken,
      onSessionInvalidated,
    });

    const result = await getCurrentUser();

    expect(result.ok).toBe(false);
    if (!result.ok) {
      expect(result.error.kind).toBe('network_error');
    }
    expect(onSessionInvalidated).not.toHaveBeenCalled();
  });
});

function createDeferred<T>() {
  let resolve!: (value: T) => void;
  const promise = new Promise<T>((res) => {
    resolve = res;
  });
  return { promise, resolve };
}

describe('apiClient session epoch isolation', () => {
  it('never retries a User A request with User B JWT when session changes before 401 arrives', async () => {
    const firstResponse = createDeferred<Response>();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockReturnValueOnce(firstResponse.promise);

    let currentEpoch = 1;
    let currentToken = 'user-a-jwt';
    const refreshAccessToken = vi.fn();
    const onSessionInvalidated = vi.fn();

    configureApiAuth({
      getAccessToken: () => currentToken,
      getSessionEpoch: () => currentEpoch,
      refreshAccessToken,
      onSessionInvalidated,
    });

    const pendingRequest = createTask('sekret użytkownika A');

    // Session switches to User B while User A's request is still in flight
    currentEpoch = 2;
    currentToken = 'user-b-jwt';

    firstResponse.resolve(
      jsonResponse({ error: { code: 'token_expired', message: 'Expired' } }, 401),
    );

    const result = await pendingRequest;

    expect(result.ok).toBe(false);
    if (!result.ok) {
      expect(result.error.kind).toBe('request_aborted');
    }
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(refreshAccessToken).not.toHaveBeenCalled();
    expect(onSessionInvalidated).not.toHaveBeenCalled();
  });

  it('discards a delayed HTTP 200 response from a previous session so stale data never reaches the UI', async () => {
    const delayedOk = createDeferred<Response>();
    vi.spyOn(globalThis, 'fetch').mockReturnValueOnce(delayedOk.promise);

    let currentEpoch = 1;

    configureApiAuth({
      getAccessToken: () => (currentEpoch === 1 ? 'user-a-jwt' : 'user-b-jwt'),
      getSessionEpoch: () => currentEpoch,
      refreshAccessToken: vi.fn(),
    });

    const pendingProfile = getCurrentUser();

    // Session changes before HTTP 200 arrives
    currentEpoch = 2;
    delayedOk.resolve(jsonResponse({ data: { user: SAMPLE_USER } }, 200));

    const result = await pendingProfile;

    expect(result.ok).toBe(false);
    if (!result.ok) {
      expect(result.error.kind).toBe('request_aborted');
    }
  });

  it('does not invalidate the new session when a delayed 401 session_revoked arrives from the previous session', async () => {
    const delayedRevoked = createDeferred<Response>();
    vi.spyOn(globalThis, 'fetch').mockReturnValueOnce(delayedRevoked.promise);

    let currentEpoch = 1;
    const onSessionInvalidated = vi.fn();

    configureApiAuth({
      getAccessToken: () => (currentEpoch === 1 ? 'user-a-jwt' : 'user-b-jwt'),
      getSessionEpoch: () => currentEpoch,
      refreshAccessToken: vi.fn(),
      onSessionInvalidated,
    });

    const pending = getCurrentUser();

    currentEpoch = 2;
    delayedRevoked.resolve(
      jsonResponse({ error: { code: 'session_revoked', message: 'Old session revoked' } }, 401),
    );

    const result = await pending;

    expect(result.ok).toBe(false);
    if (!result.ok) {
      expect(result.error.kind).toBe('request_aborted');
    }
    expect(onSessionInvalidated).not.toHaveBeenCalled();
  });

  it('aborts retry when session changes while refresh is in progress', async () => {
    const refreshDeferred = createDeferred<{ ok: true; accessToken: string }>();
    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'token_expired', message: 'Expired' } }, 401),
      );

    let currentEpoch = 1;
    const refreshAccessToken = vi.fn().mockReturnValue(refreshDeferred.promise);
    const onSessionInvalidated = vi.fn();

    configureApiAuth({
      getAccessToken: () => 'user-a-jwt',
      getSessionEpoch: () => currentEpoch,
      refreshAccessToken,
      onSessionInvalidated,
    });

    const pending = createTask('old session task');

    await vi.waitFor(() => {
      expect(refreshAccessToken).toHaveBeenCalledWith('user-a-jwt', 1);
    });

    // Session switches before refresh resolves
    currentEpoch = 2;
    refreshDeferred.resolve({ ok: true, accessToken: 'user-b-jwt' });

    const result = await pending;

    expect(result.ok).toBe(false);
    if (!result.ok) {
      expect(result.error.kind).toBe('request_aborted');
    }
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(onSessionInvalidated).not.toHaveBeenCalled();
  });

  it('discards the retried HTTP 200 response if session changes while the retry is in flight', async () => {
    const retryResponse = createDeferred<Response>();
    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        jsonResponse({ error: { code: 'token_expired', message: 'Expired' } }, 401),
      )
      .mockReturnValueOnce(retryResponse.promise);

    let currentEpoch = 1;
    const onSessionInvalidated = vi.fn();

    configureApiAuth({
      getAccessToken: () => 'user-a-stale-jwt',
      getSessionEpoch: () => currentEpoch,
      refreshAccessToken: vi.fn().mockResolvedValue({ ok: true, accessToken: 'user-a-fresh-jwt' }),
      onSessionInvalidated,
    });

    const pending = getCurrentUser();

    await vi.waitFor(() => {
      expect(fetchMock).toHaveBeenCalledTimes(2);
    });

    // Session changes while the retried request is in flight
    currentEpoch = 2;
    retryResponse.resolve(jsonResponse({ data: { user: SAMPLE_USER } }, 200));

    const result = await pending;

    expect(result.ok).toBe(false);
    if (!result.ok) {
      expect(result.error.kind).toBe('request_aborted');
    }
    expect(onSessionInvalidated).not.toHaveBeenCalled();
  });
});
