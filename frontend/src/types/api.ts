// Shared shapes for the backend's JSON API contract (see backend/config/cors.php,
// backend/bootstrap/app.php, and docs/security-contract.md).

/** Envelope returned by the backend for every successful api/* response. */
export interface ApiSuccessEnvelope<T> {
  data: T;
}

/** Body of the `error` key in a failed api/* response. */
export interface ApiErrorBody {
  code: string;
  message: string;
  /** Present only for 422 validation errors: field name -> list of messages. */
  details?: Record<string, string[]>;
}

/** Envelope returned by the backend for every failed api/* response. */
export interface ApiErrorEnvelope {
  error: ApiErrorBody;
}

/**
 * Reasons an API call can fail from the client's point of view.
 * - `network_error`: the request never reached the server (offline, DNS,
 *   connection refused, CORS rejection, ...).
 * - `request_timeout`: the client gave up waiting for a response. Covers the
 *   whole request, including reading the response body, not just waiting
 *   for headers.
 * - `request_aborted`: the caller cancelled the request itself (e.g. a
 *   component unmounted, or the user navigated away mid-poll).
 * - `invalid_response`: the server responded, but the body did not match
 *   the expected envelope shape or expected `data` schema.
 * - `api_error`: the server responded with a well-formed error envelope.
 */
export type ApiClientErrorKind =
  | 'network_error'
  | 'request_timeout'
  | 'request_aborted'
  | 'invalid_response'
  | 'api_error'
  | 'auth_coordination_error';

export interface ApiClientError {
  kind: ApiClientErrorKind;
  message: string;
  /** HTTP status code, when one was received. */
  status?: number;
  /** Machine-readable error code from the envelope (only set for `api_error`). */
  code?: string;
  /** Field -> messages map, present only for 422 validation errors. */
  details?: Record<string, string[]>;
  /** Parsed `Retry-After` delay in seconds, when provided by the backend (e.g. HTTP 429). */
  retryAfterSeconds?: number;
  /** Raw `WWW-Authenticate` response header, when provided (e.g. Bearer HTTP 401). */
  wwwAuthenticate?: string;
}

export type ApiResult<T> = { ok: true; data: T } | { ok: false; error: ApiClientError };

/** Lifecycle states of an asynchronous task run (see backend TaskRun model). */
export type TaskStatus = 'queued' | 'running' | 'succeeded' | 'failed';

/** `data` payload returned by `POST /api/tasks`. */
export interface CreateTaskPayload {
  id: string;
  status: TaskStatus;
}

export interface TaskErrorPayload {
  code: string;
  message: string;
}

/** `data` payload returned by `GET /api/tasks/{id}`. */
export interface TaskPayload {
  id: string;
  status: TaskStatus;
  /** Present only once the task has succeeded; null otherwise. */
  result: { message: string } | null;
  /** Present only once the task has failed; null otherwise. */
  error: TaskErrorPayload | null;
  attempts: number;
  created_at: string;
  updated_at: string;
  started_at: string | null;
  finished_at: string | null;
}

/** Roles supported by the backend User model. */
export type UserRole = 'user' | 'admin';

/** Safe user representation returned by auth endpoints. */
export interface AuthUser {
  id: number;
  name: string;
  email: string;
  role: UserRole;
  two_factor_enabled: boolean;
}

/** Generic success payload for operations without extra return data. */
export interface ApiActionSuccessPayload {
  success: true;
}

/** `data` payload returned by `POST /api/auth/register` and `GET /api/auth/me`. */
export interface AuthUserPayload {
  user: AuthUser;
}

/** Request payload for `POST /api/auth/register`. */
export interface RegisterRequest {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
}

/** Request payload for `POST /api/auth/login`. */
export interface LoginRequest {
  email: string;
  password: string;
}

/** `data` payload returned by `POST /api/auth/login` when 2FA is not enabled, and by `POST /api/auth/2fa/verify`. */
export interface LoginAuthenticatedPayload {
  two_factor_required: false;
  access_token: string;
  token_type: 'Bearer';
  expires_in: number;
  session_expires_at?: string;
  user: AuthUser;
}

/** `data` payload returned by `POST /api/auth/login` when 2FA verification is required. */
export interface LoginChallengePayload {
  two_factor_required: true;
  challenge_token: string;
  expires_in: number;
}

/** Discriminated union for `POST /api/auth/login` response data. */
export type LoginPayload = LoginAuthenticatedPayload | LoginChallengePayload;

/** `data` payload returned by `POST /api/auth/refresh`. */
export interface RefreshPayload {
  access_token: string;
  token_type: 'Bearer';
  expires_in: number;
  session_expires_at: string;
}

/** Request payload for `POST /api/auth/forgot-password`. */
export interface ForgotPasswordRequest {
  email: string;
}

/** Request payload for `POST /api/auth/reset-password`. */
export interface ResetPasswordRequest {
  email: string;
  token: string;
  password: string;
  password_confirmation: string;
}

/** Second-factor input enforcing exactly one of `code` or `recovery_code`. */
export type SecondFactorInput = { code: string } | { recovery_code: string };

/** Request payload for `POST /api/auth/2fa/verify`. */
export type VerifyTwoFactorRequest = { challenge_token: string } & SecondFactorInput;

/** Request payload for `POST /api/auth/2fa/setup`. */
export interface TwoFactorSetupRequest {
  current_password: string;
}

/** `data` payload returned by `POST /api/auth/2fa/setup`. */
export interface TwoFactorSetupPayload {
  secret: string;
  otpauth_uri: string;
  expires_at: string;
}

/** Request payload for `POST /api/auth/2fa/confirm`. */
export interface TwoFactorConfirmRequest {
  code: string;
}

/** `data` payload returned by `POST /api/auth/2fa/confirm` and `POST /api/auth/2fa/recovery-codes`. */
export interface RecoveryCodesPayload {
  recovery_codes: string[];
}

/** Request payload for `DELETE /api/auth/2fa` and `POST /api/auth/2fa/recovery-codes`. */
export type TwoFactorReauthRequest = { current_password: string } & SecondFactorInput;

/** Supported dietary preference identifiers returned and accepted by the profile API. */
export type DietType = 'omnivore' | 'vegetarian' | 'vegan' | 'pescatarian' | 'flexitarian';

/** Supported nutrition goal identifiers returned and accepted by the profile API. */
export type NutritionGoal = 'maintain' | 'lose_weight' | 'gain_muscle';

/** Profile representation returned inside `GET /api/profile` and `PATCH /api/profile`. */
export interface UserProfile {
  diet_type: DietType | null;
  allergies: string[];
  intolerances: string[];
  food_preferences: string[];
  food_restrictions: string[];
  nutrition_goal: NutritionGoal | null;
  daily_calorie_target: number | null;
  protein_target_g: number | null;
  carbohydrate_target_g: number | null;
  fat_target_g: number | null;
  created_at: string | null;
  updated_at: string | null;
}

/** `data` payload returned by `GET /api/profile` and `PATCH /api/profile`. */
export interface UserProfilePayload {
  user: AuthUser;
  profile: UserProfile;
}

/** Partial update request payload for `PATCH /api/profile`. */
export interface UpdateProfileRequest {
  name?: string;
  diet_type?: DietType | null;
  allergies?: string[];
  intolerances?: string[];
  food_preferences?: string[];
  food_restrictions?: string[];
  nutrition_goal?: NutritionGoal | null;
  daily_calorie_target?: number | null;
  protein_target_g?: number | null;
  carbohydrate_target_g?: number | null;
  fat_target_g?: number | null;
}
