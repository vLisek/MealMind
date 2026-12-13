import type {
  ApiActionSuccessPayload,
  ApiClientError,
  ApiErrorEnvelope,
  ApiResult,
  ApiSuccessEnvelope,
  AuthUser,
  AuthUserPayload,
  CreateTaskPayload,
  ForgotPasswordRequest,
  LoginAuthenticatedPayload,
  LoginChallengePayload,
  LoginPayload,
  LoginRequest,
  RecoveryCodesPayload,
  RefreshPayload,
  RegisterRequest,
  ResetPasswordRequest,
  TaskErrorPayload,
  TaskPayload,
  TaskStatus,
  TwoFactorConfirmRequest,
  TwoFactorReauthRequest,
  TwoFactorSetupPayload,
  TwoFactorSetupRequest,
  UserRole,
  VerifyTwoFactorRequest,
  DietType,
  NutritionGoal,
  UpdateProfileRequest,
  UserProfile,
  UserProfilePayload,
} from '../types/api';

/**
 * Base URL for the backend API, e.g. "http://localhost:8000/api".
 * Falls back to the local dev default so the app still runs if the env
 * var is missing, instead of silently requesting a relative "/undefined".
 */
const API_BASE_URL = String(
  (import.meta.env.VITE_API_BASE_URL as string | undefined) ?? 'http://localhost:8000/api',
).replace(/\/+$/, '');

/** Default time to wait for a response before treating it as a timeout. */
const DEFAULT_TIMEOUT_MS = 10_000;

/** Custom CSRF header required by cookie-using auth endpoints. */
const CSRF_HEADER_NAME = 'X-MealMind-CSRF';
const CSRF_HEADER_VALUE = '1';

/** Error codes indicating that an access JWT may be refreshed and the request retried once. */
const REFRESH_ELIGIBLE_AUTH_CODES: ReadonlySet<string> = new Set([
  'token_expired',
  'invalid_token',
  'unauthenticated',
]);

/** Error codes indicating that the backend session is already permanently invalid. */
const TERMINAL_SESSION_CODES: ReadonlySet<string> = new Set(['session_revoked', 'session_expired']);

export type ApiAuthRefreshResult =
  | { ok: true; accessToken: string }
  | { ok: false; error: ApiClientError; sessionInvalidated: boolean };

export interface ApiAuthAdapter {
  getAccessToken: () => string | null;
  getSessionEpoch?: () => number;
  refreshAccessToken: (
    failedAccessToken: string | null,
    expectedSessionEpoch?: number,
  ) => Promise<ApiAuthRefreshResult>;
  onSessionInvalidated?: (error: ApiClientError, expectedSessionEpoch?: number) => void;
}

const STALE_SESSION_ABORT_ERROR: ApiClientError = {
  kind: 'request_aborted',
  message: 'Request was aborted because the active session changed.',
};

let activeAuthAdapter: ApiAuthAdapter | null = null;

/**
 * Connects the shared HTTP client with the application's auth session manager.
 * Returns a cleanup function that unregisters only if this adapter is still active.
 */
export function configureApiAuth(adapter: ApiAuthAdapter): () => void {
  activeAuthAdapter = adapter;

  return () => {
    if (activeAuthAdapter === adapter) {
      activeAuthAdapter = null;
    }
  };
}

/** Resets any registered auth adapter (intended for tests and teardown). */
export function resetApiAuth(): void {
  activeAuthAdapter = null;
}

function buildUrl(path: string): string {
  return `${API_BASE_URL}${path.startsWith('/') ? path : `/${path}`}`;
}

function isPlainObject(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function isApiSuccessEnvelope(value: unknown): value is ApiSuccessEnvelope<unknown> {
  return isPlainObject(value) && 'data' in value;
}

function parseErrorDetails(value: unknown): Record<string, string[]> | undefined {
  if (!isPlainObject(value)) {
    return undefined;
  }

  const parsed: Record<string, string[]> = {};

  for (const [field, messages] of Object.entries(value)) {
    if (Array.isArray(messages)) {
      const stringMessages = messages.filter((item): item is string => typeof item === 'string');
      if (stringMessages.length > 0) {
        parsed[field] = stringMessages;
      }
    }
  }

  return Object.keys(parsed).length > 0 ? parsed : undefined;
}

function isApiErrorEnvelope(value: unknown): value is ApiErrorEnvelope {
  if (!isPlainObject(value) || !isPlainObject(value.error)) {
    return false;
  }

  const error = value.error;

  return typeof error.code === 'string' && typeof error.message === 'string';
}

function parseRetryAfterSeconds(headerValue: string | null): number | undefined {
  if (!headerValue) {
    return undefined;
  }

  const trimmed = headerValue.trim();

  if (trimmed.length === 0) {
    return undefined;
  }

  if (/^\d+$/.test(trimmed)) {
    return Math.max(0, Number.parseInt(trimmed, 10));
  }

  const timestamp = Date.parse(trimmed);
  if (!Number.isNaN(timestamp)) {
    return Math.max(0, Math.ceil((timestamp - Date.now()) / 1000));
  }

  return undefined;
}

export type HttpMethod = 'GET' | 'POST' | 'PATCH' | 'DELETE';

export interface RequestOptions<T> {
  method?: HttpMethod;
  body?: unknown;
  timeoutMs?: number;
  signal?: AbortSignal;
  /** Authentication mode for this request. */
  auth?: 'none' | 'bearer';
  /** Explicit access token override (used e.g. during bootstrap before state commits). */
  accessToken?: string;
  /** Whether to send `X-MealMind-CSRF: 1` and JSON content type. */
  csrf?: boolean;
  /** Fetch credentials policy (`include` for refresh cookie endpoints). */
  credentials?: RequestCredentials;
  /** Controls whether a bearer 401 may trigger a single refresh-and-retry attempt. */
  retryOnAuthError?: boolean;
  /**
   * Validates the unwrapped `data` payload for this specific call. When
   * provided, a 2xx response whose `data` does not pass is treated as
   * `invalid_response` instead of being handed to the caller as-is.
   */
  validateData?: (value: unknown) => value is T;
}

export type CallOptions = Pick<RequestOptions<unknown>, 'timeoutMs' | 'signal'>;
export type AuthenticatedCallOptions = Pick<
  RequestOptions<unknown>,
  'timeoutMs' | 'signal' | 'accessToken' | 'retryOnAuthError'
>;

async function executeRequest<T>(
  path: string,
  options: RequestOptions<T>,
  resolvedAccessToken: string | null,
): Promise<ApiResult<T>> {
  const {
    method = 'GET',
    body,
    timeoutMs = DEFAULT_TIMEOUT_MS,
    signal,
    csrf = false,
    credentials,
    validateData,
  } = options;

  if (signal?.aborted) {
    return {
      ok: false,
      error: { kind: 'request_aborted', message: 'Request was aborted before it started.' },
    };
  }

  const controller = new AbortController();

  let timedOut = false;
  const timeoutId = setTimeout(() => {
    timedOut = true;
    controller.abort();
  }, timeoutMs);

  let externallyAborted = false;
  const onExternalAbort = () => {
    externallyAborted = true;
    controller.abort();
  };
  signal?.addEventListener('abort', onExternalAbort);

  const cleanup = () => {
    clearTimeout(timeoutId);
    signal?.removeEventListener('abort', onExternalAbort);
  };

  const classifyAbort = (): ApiClientError => {
    if (externallyAborted) {
      return { kind: 'request_aborted', message: 'Request was aborted.' };
    }

    return { kind: 'request_timeout', message: `Request timed out after ${timeoutMs}ms.` };
  };

  const requestBody = body !== undefined ? body : csrf ? {} : undefined;
  const headers: Record<string, string> = {
    Accept: 'application/json',
  };

  if (requestBody !== undefined) {
    headers['Content-Type'] = 'application/json';
  }

  if (csrf) {
    headers[CSRF_HEADER_NAME] = CSRF_HEADER_VALUE;
  }

  if (resolvedAccessToken !== null && resolvedAccessToken.length > 0) {
    headers.Authorization = `Bearer ${resolvedAccessToken}`;
  }

  let response: Response;

  try {
    const fetchInit: RequestInit = {
      method,
      headers,
      body: requestBody !== undefined ? JSON.stringify(requestBody) : undefined,
      signal: controller.signal,
    };

    if (credentials !== undefined) {
      fetchInit.credentials = credentials;
    }

    response = await fetch(buildUrl(path), fetchInit);
  } catch (cause) {
    cleanup();

    if (externallyAborted || timedOut) {
      return { ok: false, error: classifyAbort() };
    }

    return {
      ok: false,
      error: {
        kind: 'network_error',
        message: cause instanceof Error ? cause.message : 'Network request failed.',
      },
    };
  }

  const retryAfterSeconds = parseRetryAfterSeconds(response.headers?.get('Retry-After') ?? null);
  const wwwAuthenticateHeader = response.headers?.get('WWW-Authenticate')?.trim();
  const wwwAuthenticate =
    wwwAuthenticateHeader && wwwAuthenticateHeader.length > 0 ? wwwAuthenticateHeader : undefined;

  let parsedBody: unknown;

  try {
    const text = await response.text();
    parsedBody = text.length > 0 ? JSON.parse(text) : undefined;
  } catch (cause) {
    cleanup();

    if (externallyAborted || timedOut) {
      return { ok: false, error: classifyAbort() };
    }

    return {
      ok: false,
      error: {
        kind: 'invalid_response',
        message:
          cause instanceof SyntaxError
            ? 'The server response was not valid JSON.'
            : 'Reading the server response failed.',
        status: response.status,
      },
    };
  }

  cleanup();

  const isSuccess = response.status >= 200 && response.status < 300;

  if (isSuccess) {
    if (!isApiSuccessEnvelope(parsedBody)) {
      return {
        ok: false,
        error: {
          kind: 'invalid_response',
          message: 'The server response did not match the expected "data" envelope.',
          status: response.status,
        },
      };
    }

    if (validateData && !validateData(parsedBody.data)) {
      return {
        ok: false,
        error: {
          kind: 'invalid_response',
          message: 'The server response "data" did not match the expected shape.',
          status: response.status,
        },
      };
    }

    return { ok: true, data: parsedBody.data as T };
  }

  if (!isApiErrorEnvelope(parsedBody)) {
    return {
      ok: false,
      error: {
        kind: 'invalid_response',
        message: 'The server returned an error but it did not match the expected envelope.',
        status: response.status,
        ...(retryAfterSeconds !== undefined ? { retryAfterSeconds } : {}),
        ...(wwwAuthenticate !== undefined ? { wwwAuthenticate } : {}),
      },
    };
  }

  const details = parseErrorDetails(parsedBody.error.details);

  return {
    ok: false,
    error: {
      kind: 'api_error',
      message: parsedBody.error.message,
      status: response.status,
      code: parsedBody.error.code,
      ...(details !== undefined ? { details } : {}),
      ...(retryAfterSeconds !== undefined ? { retryAfterSeconds } : {}),
      ...(wwwAuthenticate !== undefined ? { wwwAuthenticate } : {}),
    },
  };
}

/**
 * Calls the backend API and classifies the outcome into a result the UI can
 * branch on directly, without inspecting fetch internals.
 *
 * There is intentionally no automatic retry for network errors or timeouts.
 * For `auth: 'bearer'` requests only, a single controlled retry is performed
 * after refreshing the access JWT when the server rejects authentication with
 * a token-expiry / invalid-token error code.
 */
async function apiFetch<T>(path: string, options: RequestOptions<T> = {}): Promise<ApiResult<T>> {
  const { auth = 'none', accessToken, retryOnAuthError = true } = options;

  const adapter = activeAuthAdapter;
  const requestSessionEpoch =
    auth === 'bearer' && adapter?.getSessionEpoch ? adapter.getSessionEpoch() : undefined;

  const hasSessionChanged = (): boolean => {
    if (auth !== 'bearer' || requestSessionEpoch === undefined) {
      return false;
    }

    if (activeAuthAdapter !== adapter || !adapter?.getSessionEpoch) {
      return true;
    }

    return adapter.getSessionEpoch() !== requestSessionEpoch;
  };

  const notifySessionInvalidated = (error: ApiClientError): void => {
    if (hasSessionChanged()) {
      return;
    }

    if (requestSessionEpoch !== undefined) {
      adapter?.onSessionInvalidated?.(error, requestSessionEpoch);
    } else {
      adapter?.onSessionInvalidated?.(error);
    }
  };

  const resolvedAccessToken =
    auth === 'bearer' ? (accessToken ?? adapter?.getAccessToken() ?? null) : null;

  const result = await executeRequest(path, options, resolvedAccessToken);

  // Checkpoint 1: discard any stale response (including HTTP 200 or 401) if session changed.
  if (hasSessionChanged()) {
    return { ok: false, error: STALE_SESSION_ABORT_ERROR };
  }

  if (result.ok || auth !== 'bearer' || result.error.kind !== 'api_error') {
    return result;
  }

  if (result.error.status !== 401) {
    return result;
  }

  const errorCode = result.error.code;

  if (errorCode && TERMINAL_SESSION_CODES.has(errorCode)) {
    notifySessionInvalidated(result.error);
    return result;
  }

  if (!retryOnAuthError || !adapter || !errorCode || !REFRESH_ELIGIBLE_AUTH_CODES.has(errorCode)) {
    return result;
  }

  if (options.signal?.aborted) {
    return {
      ok: false,
      error: { kind: 'request_aborted', message: 'Request was aborted.' },
    };
  }

  // Checkpoint 2: verify session epoch before initiating token refresh.
  if (hasSessionChanged()) {
    return { ok: false, error: STALE_SESSION_ABORT_ERROR };
  }

  const refreshResult =
    requestSessionEpoch !== undefined
      ? await adapter.refreshAccessToken(resolvedAccessToken, requestSessionEpoch)
      : await adapter.refreshAccessToken(resolvedAccessToken);

  if (options.signal?.aborted) {
    return {
      ok: false,
      error: { kind: 'request_aborted', message: 'Request was aborted.' },
    };
  }

  // Checkpoint 3: verify session epoch after token refresh finishes.
  if (hasSessionChanged()) {
    return { ok: false, error: STALE_SESSION_ABORT_ERROR };
  }

  if (!refreshResult.ok) {
    if (refreshResult.sessionInvalidated) {
      notifySessionInvalidated(refreshResult.error);
    }

    return { ok: false, error: refreshResult.error };
  }

  // Checkpoint 4: verify session epoch immediately before retrying the request.
  if (hasSessionChanged()) {
    return { ok: false, error: STALE_SESSION_ABORT_ERROR };
  }

  const retryResult = await executeRequest(
    path,
    { ...options, retryOnAuthError: false },
    refreshResult.accessToken,
  );

  // Checkpoint 5: discard any stale response from the retried request (including HTTP 200).
  if (hasSessionChanged()) {
    return { ok: false, error: STALE_SESSION_ABORT_ERROR };
  }

  if (
    !retryResult.ok &&
    retryResult.error.kind === 'api_error' &&
    retryResult.error.status === 401 &&
    retryResult.error.code &&
    (TERMINAL_SESSION_CODES.has(retryResult.error.code) ||
      REFRESH_ELIGIBLE_AUTH_CODES.has(retryResult.error.code))
  ) {
    // Checkpoint 6: verify session epoch before invalidating the active session.
    notifySessionInvalidated(retryResult.error);
  }

  return retryResult;
}

/* -------------------------------------------------------------------------- */
/* Response payload validators                                                */
/* -------------------------------------------------------------------------- */

export interface StatusPayload {
  status: string;
}

function isStatusPayload(value: unknown): value is StatusPayload {
  return isPlainObject(value) && typeof value.status === 'string' && value.status.length > 0;
}

const TASK_STATUSES: ReadonlySet<TaskStatus> = new Set([
  'queued',
  'running',
  'succeeded',
  'failed',
]);

function isTaskStatus(value: unknown): value is TaskStatus {
  return typeof value === 'string' && TASK_STATUSES.has(value as TaskStatus);
}

function isTaskErrorPayload(value: unknown): value is TaskErrorPayload {
  return (
    isPlainObject(value) && typeof value.code === 'string' && typeof value.message === 'string'
  );
}

function isCreateTaskPayload(value: unknown): value is CreateTaskPayload {
  return isPlainObject(value) && typeof value.id === 'string' && isTaskStatus(value.status);
}

function isTaskPayload(value: unknown): value is TaskPayload {
  if (!isPlainObject(value) || typeof value.id !== 'string' || !isTaskStatus(value.status)) {
    return false;
  }

  const result = value.result;
  const hasValidResult =
    result === null || (isPlainObject(result) && typeof result.message === 'string');

  const error = value.error;
  const hasValidError = error === null || isTaskErrorPayload(error);

  return (
    hasValidResult &&
    hasValidError &&
    typeof value.attempts === 'number' &&
    typeof value.created_at === 'string' &&
    typeof value.updated_at === 'string' &&
    (value.started_at === null || typeof value.started_at === 'string') &&
    (value.finished_at === null || typeof value.finished_at === 'string')
  );
}

const USER_ROLES: ReadonlySet<UserRole> = new Set(['user', 'admin']);

function isUserRole(value: unknown): value is UserRole {
  return typeof value === 'string' && USER_ROLES.has(value as UserRole);
}

function isAuthUser(value: unknown): value is AuthUser {
  return (
    isPlainObject(value) &&
    typeof value.id === 'number' &&
    Number.isInteger(value.id) &&
    typeof value.name === 'string' &&
    typeof value.email === 'string' &&
    isUserRole(value.role) &&
    typeof value.two_factor_enabled === 'boolean'
  );
}

function isApiActionSuccessPayload(value: unknown): value is ApiActionSuccessPayload {
  return isPlainObject(value) && value.success === true;
}

function isAuthUserPayload(value: unknown): value is AuthUserPayload {
  return isPlainObject(value) && isAuthUser(value.user);
}

function isLoginAuthenticatedPayload(value: unknown): value is LoginAuthenticatedPayload {
  return (
    isPlainObject(value) &&
    value.two_factor_required === false &&
    typeof value.access_token === 'string' &&
    value.access_token.length > 0 &&
    value.token_type === 'Bearer' &&
    typeof value.expires_in === 'number' &&
    value.expires_in > 0 &&
    (value.session_expires_at === undefined ||
      (typeof value.session_expires_at === 'string' && value.session_expires_at.length > 0)) &&
    isAuthUser(value.user)
  );
}

function isLoginChallengePayload(value: unknown): value is LoginChallengePayload {
  return (
    isPlainObject(value) &&
    value.two_factor_required === true &&
    typeof value.challenge_token === 'string' &&
    value.challenge_token.length > 0 &&
    typeof value.expires_in === 'number' &&
    value.expires_in > 0
  );
}

function isLoginPayload(value: unknown): value is LoginPayload {
  return isLoginAuthenticatedPayload(value) || isLoginChallengePayload(value);
}

function isRefreshPayload(value: unknown): value is RefreshPayload {
  return (
    isPlainObject(value) &&
    typeof value.access_token === 'string' &&
    value.access_token.length > 0 &&
    value.token_type === 'Bearer' &&
    typeof value.expires_in === 'number' &&
    value.expires_in > 0 &&
    typeof value.session_expires_at === 'string' &&
    value.session_expires_at.length > 0
  );
}

function isTwoFactorSetupPayload(value: unknown): value is TwoFactorSetupPayload {
  return (
    isPlainObject(value) &&
    typeof value.secret === 'string' &&
    value.secret.length > 0 &&
    typeof value.otpauth_uri === 'string' &&
    value.otpauth_uri.length > 0 &&
    typeof value.expires_at === 'string' &&
    value.expires_at.length > 0
  );
}

function isRecoveryCodesPayload(value: unknown): value is RecoveryCodesPayload {
  return (
    isPlainObject(value) &&
    Array.isArray(value.recovery_codes) &&
    value.recovery_codes.length > 0 &&
    value.recovery_codes.every((item) => typeof item === 'string' && item.length > 0)
  );
}

const DIET_TYPES: ReadonlySet<DietType> = new Set([
  'omnivore',
  'vegetarian',
  'vegan',
  'pescatarian',
  'flexitarian',
]);

const NUTRITION_GOALS: ReadonlySet<NutritionGoal> = new Set([
  'maintain',
  'lose_weight',
  'gain_muscle',
]);

function isDietType(value: unknown): value is DietType {
  return typeof value === 'string' && DIET_TYPES.has(value as DietType);
}

function isNutritionGoal(value: unknown): value is NutritionGoal {
  return typeof value === 'string' && NUTRITION_GOALS.has(value as NutritionGoal);
}

function isStringArray(value: unknown): value is string[] {
  return Array.isArray(value) && value.every((item) => typeof item === 'string');
}

function isNullableInteger(value: unknown): value is number | null {
  return value === null || (typeof value === 'number' && Number.isInteger(value));
}

function isNullableFiniteNumber(value: unknown): value is number | null {
  return value === null || (typeof value === 'number' && Number.isFinite(value));
}

function isUserProfile(value: unknown): value is UserProfile {
  return (
    isPlainObject(value) &&
    (value.diet_type === null || isDietType(value.diet_type)) &&
    isStringArray(value.allergies) &&
    isStringArray(value.intolerances) &&
    isStringArray(value.food_preferences) &&
    isStringArray(value.food_restrictions) &&
    (value.nutrition_goal === null || isNutritionGoal(value.nutrition_goal)) &&
    isNullableInteger(value.daily_calorie_target) &&
    (value.daily_calorie_target === null || value.daily_calorie_target > 0) &&
    isNullableFiniteNumber(value.protein_target_g) &&
    (value.protein_target_g === null || value.protein_target_g >= 0) &&
    isNullableFiniteNumber(value.carbohydrate_target_g) &&
    (value.carbohydrate_target_g === null || value.carbohydrate_target_g >= 0) &&
    isNullableFiniteNumber(value.fat_target_g) &&
    (value.fat_target_g === null || value.fat_target_g >= 0) &&
    (value.created_at === null || typeof value.created_at === 'string') &&
    (value.updated_at === null || typeof value.updated_at === 'string')
  );
}

function isUserProfilePayload(value: unknown): value is UserProfilePayload {
  return isPlainObject(value) && isAuthUser(value.user) && isUserProfile(value.profile);
}

function buildSecondFactorBody(
  input: { code: string } | { recovery_code: string },
): { code: string } | { recovery_code: string } {
  if ('code' in input) {
    return { code: input.code };
  }

  return { recovery_code: input.recovery_code };
}

/* -------------------------------------------------------------------------- */
/* System and task endpoints                                                  */
/* -------------------------------------------------------------------------- */

/** Demo call used to verify frontend <-> backend connectivity end to end. */
export function getStatus(options?: CallOptions) {
  return apiFetch<StatusPayload>('/status', {
    method: 'GET',
    validateData: isStatusPayload,
    ...options,
  });
}

/** Queues a new demo "echo" task run (#9 / #24). Requires Bearer JWT. */
export function createTask(message: string, options?: AuthenticatedCallOptions) {
  return apiFetch<CreateTaskPayload>('/tasks', {
    method: 'POST',
    auth: 'bearer',
    body: { message },
    validateData: isCreateTaskPayload,
    ...options,
  });
}

/** Fetches the current state of a task run created via {@link createTask}. Requires Bearer JWT. */
export function getTask(id: string, options?: AuthenticatedCallOptions) {
  return apiFetch<TaskPayload>(`/tasks/${encodeURIComponent(id)}`, {
    method: 'GET',
    auth: 'bearer',
    validateData: isTaskPayload,
    ...options,
  });
}

/* -------------------------------------------------------------------------- */
/* Authentication endpoints (#23, #25, #26)                                   */
/* -------------------------------------------------------------------------- */

export function registerAccount(payload: RegisterRequest, options?: CallOptions) {
  return apiFetch<AuthUserPayload>('/auth/register', {
    method: 'POST',
    body: payload,
    validateData: isAuthUserPayload,
    ...options,
  });
}

export function loginAccount(payload: LoginRequest, options?: CallOptions) {
  return apiFetch<LoginPayload>('/auth/login', {
    method: 'POST',
    csrf: true,
    credentials: 'include',
    body: payload,
    validateData: isLoginPayload,
    ...options,
  });
}

export function refreshSessionToken(options?: CallOptions) {
  return apiFetch<RefreshPayload>('/auth/refresh', {
    method: 'POST',
    csrf: true,
    credentials: 'include',
    validateData: isRefreshPayload,
    ...options,
  });
}

export function logoutAccount(options?: CallOptions) {
  return apiFetch<ApiActionSuccessPayload>('/auth/logout', {
    method: 'POST',
    csrf: true,
    credentials: 'include',
    validateData: isApiActionSuccessPayload,
    ...options,
  });
}

export function getCurrentUser(options?: AuthenticatedCallOptions) {
  return apiFetch<AuthUserPayload>('/auth/me', {
    method: 'GET',
    auth: 'bearer',
    validateData: isAuthUserPayload,
    ...options,
  });
}

export function requestPasswordReset(payload: ForgotPasswordRequest, options?: CallOptions) {
  return apiFetch<ApiActionSuccessPayload>('/auth/forgot-password', {
    method: 'POST',
    body: payload,
    validateData: isApiActionSuccessPayload,
    ...options,
  });
}

export function resetPassword(payload: ResetPasswordRequest, options?: CallOptions) {
  return apiFetch<ApiActionSuccessPayload>('/auth/reset-password', {
    method: 'POST',
    body: payload,
    validateData: isApiActionSuccessPayload,
    ...options,
  });
}

export function verifyTwoFactor(payload: VerifyTwoFactorRequest, options?: CallOptions) {
  return apiFetch<LoginAuthenticatedPayload>('/auth/2fa/verify', {
    method: 'POST',
    csrf: true,
    credentials: 'include',
    body: {
      challenge_token: payload.challenge_token,
      ...buildSecondFactorBody(payload),
    },
    validateData: isLoginAuthenticatedPayload,
    ...options,
  });
}

export function setupTwoFactor(payload: TwoFactorSetupRequest, options?: AuthenticatedCallOptions) {
  return apiFetch<TwoFactorSetupPayload>('/auth/2fa/setup', {
    method: 'POST',
    auth: 'bearer',
    body: payload,
    validateData: isTwoFactorSetupPayload,
    ...options,
  });
}

export function confirmTwoFactor(
  payload: TwoFactorConfirmRequest,
  options?: AuthenticatedCallOptions,
) {
  return apiFetch<RecoveryCodesPayload>('/auth/2fa/confirm', {
    method: 'POST',
    auth: 'bearer',
    body: payload,
    validateData: isRecoveryCodesPayload,
    ...options,
  });
}

export function disableTwoFactor(
  payload: TwoFactorReauthRequest,
  options?: AuthenticatedCallOptions,
) {
  return apiFetch<ApiActionSuccessPayload>('/auth/2fa', {
    method: 'DELETE',
    auth: 'bearer',
    body: {
      current_password: payload.current_password,
      ...buildSecondFactorBody(payload),
    },
    validateData: isApiActionSuccessPayload,
    ...options,
  });
}

export function regenerateRecoveryCodes(
  payload: TwoFactorReauthRequest,
  options?: AuthenticatedCallOptions,
) {
  return apiFetch<RecoveryCodesPayload>('/auth/2fa/recovery-codes', {
    method: 'POST',
    auth: 'bearer',
    body: {
      current_password: payload.current_password,
      ...buildSecondFactorBody(payload),
    },
    validateData: isRecoveryCodesPayload,
    ...options,
  });
}

/* -------------------------------------------------------------------------- */
/* Profile and dietary preferences endpoints (#30)                            */
/* -------------------------------------------------------------------------- */

export function getProfile(options?: AuthenticatedCallOptions) {
  return apiFetch<UserProfilePayload>('/profile', {
    method: 'GET',
    auth: 'bearer',
    validateData: isUserProfilePayload,
    ...options,
  });
}

export function updateProfile(payload: UpdateProfileRequest, options?: AuthenticatedCallOptions) {
  return apiFetch<UserProfilePayload>('/profile', {
    method: 'PATCH',
    auth: 'bearer',
    body: payload,
    validateData: isUserProfilePayload,
    ...options,
  });
}

// Exported for testing and for future endpoints to reuse.
export { apiFetch };
