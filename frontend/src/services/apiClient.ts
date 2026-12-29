import type {
  ApiActionSuccessPayload,
  ApiClientError,
  ApiErrorEnvelope,
  ApiResult,
  ApiSuccessEnvelope,
  AuthUser,
  AuthUserPayload,
  CreateTaskPayload,
  DietType,
  ForgotPasswordRequest,
  LoginAuthenticatedPayload,
  LoginChallengePayload,
  LoginPayload,
  LoginRequest,
  NutritionGoal,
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
  UpdateProfileRequest,
  UserProfile,
  UserProfilePayload,
  UserRole,
  VerifyTwoFactorRequest,
} from '../types/api';

const API_BASE_URL = String(
  (import.meta.env.VITE_API_BASE_URL as string | undefined) ?? 'http://localhost:8000/api',
).replace(/\/+$/, '');

const DEFAULT_TIMEOUT_MS = 10_000;
const CSRF_HEADER_NAME = 'X-MealMind-CSRF';
const CSRF_HEADER_VALUE = '1';

const REFRESH_ELIGIBLE_AUTH_CODES: ReadonlySet<string> = new Set([
  'token_expired',
  'invalid_token',
  'unauthenticated',
]);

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

export function configureApiAuth(adapter: ApiAuthAdapter): () => void {
  activeAuthAdapter = adapter;

  return () => {
    if (activeAuthAdapter === adapter) {
      activeAuthAdapter = null;
    }
  };
}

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
  /**
   * - `none`: never attaches an `Authorization` header.
   * - `bearer`: always attaches Bearer JWT and performs single-flight refresh on 401.
   * - `optional`: attaches Bearer JWT (with refresh) when a token is available;
   *   sends an anonymous request without `Authorization` when unauthenticated.
   */
  auth?: 'none' | 'bearer' | 'optional';
  accessToken?: string;
  csrf?: boolean;
  credentials?: RequestCredentials;
  retryOnAuthError?: boolean;
  validateData?: (value: unknown) => value is T;
}

export type CallOptions = Pick<RequestOptions<unknown>, 'timeoutMs' | 'signal'>;
export type AuthenticatedCallOptions = Pick<
  RequestOptions<unknown>,
  'timeoutMs' | 'signal' | 'accessToken' | 'retryOnAuthError'
>;
export type BlobCallOptions = AuthenticatedCallOptions & {
  auth?: 'bearer' | 'optional';
};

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

  const isFormData = typeof FormData !== 'undefined' && body instanceof FormData;
  const requestBody = body !== undefined ? body : csrf ? {} : undefined;
  const headers: Record<string, string> = {
    Accept: 'application/json',
  };

  if (requestBody !== undefined && !isFormData) {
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
      body:
        requestBody !== undefined
          ? isFormData
            ? (requestBody as FormData)
            : JSON.stringify(requestBody)
          : undefined,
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

async function executeBlobRequest(
  path: string,
  options: AuthenticatedCallOptions,
  resolvedAccessToken: string | null,
): Promise<ApiResult<Blob>> {
  const { timeoutMs = DEFAULT_TIMEOUT_MS, signal } = options;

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

  const headers: Record<string, string> = {
    Accept: 'image/webp,image/png,image/jpeg,application/json',
  };

  if (resolvedAccessToken !== null && resolvedAccessToken.length > 0) {
    headers.Authorization = `Bearer ${resolvedAccessToken}`;
  }

  let response: Response;

  try {
    response = await fetch(buildUrl(path), {
      method: 'GET',
      headers,
      signal: controller.signal,
    });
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

  if (response.status >= 200 && response.status < 300) {
    try {
      const blob = await response.blob();
      cleanup();
      return { ok: true, data: blob };
    } catch {
      cleanup();
      if (externallyAborted || timedOut) {
        return { ok: false, error: classifyAbort() };
      }

      return {
        ok: false,
        error: {
          kind: 'invalid_response',
          message: 'Reading the binary response failed.',
          status: response.status,
        },
      };
    }
  }

  let parsedBody: unknown;

  try {
    const text = await response.text();
    parsedBody = text.length > 0 ? JSON.parse(text) : undefined;
  } catch {
    cleanup();

    if (externallyAborted || timedOut) {
      return { ok: false, error: classifyAbort() };
    }

    return {
      ok: false,
      error: {
        kind: 'invalid_response',
        message: 'The server returned an unexpected error response.',
        status: response.status,
      },
    };
  }

  cleanup();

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

async function runWithBearerRetry<T>(
  executor: (token: string | null) => Promise<ApiResult<T>>,
  options: {
    auth?: 'none' | 'bearer' | 'optional';
    accessToken?: string;
    retryOnAuthError?: boolean;
    signal?: AbortSignal;
  },
): Promise<ApiResult<T>> {
  const { auth = 'none', accessToken, retryOnAuthError = true } = options;

  const adapter = activeAuthAdapter;
  const resolvedAccessToken =
    auth === 'bearer' || auth === 'optional'
      ? (accessToken ?? adapter?.getAccessToken() ?? null)
      : null;

  const usesBearerSession =
    auth === 'bearer' ||
    (auth === 'optional' && resolvedAccessToken !== null && resolvedAccessToken.length > 0);

  const requestSessionEpoch =
    usesBearerSession && adapter?.getSessionEpoch ? adapter.getSessionEpoch() : undefined;

  const hasSessionChanged = (): boolean => {
    if (!usesBearerSession || requestSessionEpoch === undefined) {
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

  const result = await executor(resolvedAccessToken);

  if (hasSessionChanged()) {
    return { ok: false, error: STALE_SESSION_ABORT_ERROR };
  }

  if (result.ok || !usesBearerSession || result.error.kind !== 'api_error') {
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

  if (hasSessionChanged()) {
    return { ok: false, error: STALE_SESSION_ABORT_ERROR };
  }

  if (!refreshResult.ok) {
    if (refreshResult.sessionInvalidated) {
      notifySessionInvalidated(refreshResult.error);
    }

    return { ok: false, error: refreshResult.error };
  }

  if (hasSessionChanged()) {
    return { ok: false, error: STALE_SESSION_ABORT_ERROR };
  }

  const retryResult = await executor(refreshResult.accessToken);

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
    notifySessionInvalidated(retryResult.error);
  }

  return retryResult;
}

async function apiFetch<T>(path: string, options: RequestOptions<T> = {}): Promise<ApiResult<T>> {
  return runWithBearerRetry((token) => executeRequest(path, options, token), {
    auth: options.auth ?? 'none',
    accessToken: options.accessToken,
    retryOnAuthError: options.retryOnAuthError ?? true,
    signal: options.signal,
  });
}

/**
 * Fetches binary content (such as private or public recipe images) with optional
 * Bearer JWT authentication and single-flight token refresh support.
 */
async function apiFetchBlob(path: string, options: BlobCallOptions = {}): Promise<ApiResult<Blob>> {
  return runWithBearerRetry((token) => executeBlobRequest(path, options, token), {
    auth: options.auth ?? 'optional',
    accessToken: options.accessToken,
    retryOnAuthError: options.retryOnAuthError ?? true,
    signal: options.signal,
  });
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

export function getStatus(options?: CallOptions) {
  return apiFetch<StatusPayload>('/status', {
    method: 'GET',
    validateData: isStatusPayload,
    ...options,
  });
}

export function createTask(message: string, options?: AuthenticatedCallOptions) {
  return apiFetch<CreateTaskPayload>('/tasks', {
    method: 'POST',
    auth: 'bearer',
    body: { message },
    validateData: isCreateTaskPayload,
    ...options,
  });
}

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

export { apiFetch, apiFetchBlob };
