// Shared shapes for the backend's JSON API contract (see backend/config/cors.php
// and backend/bootstrap/app.php for the server-side side of this contract).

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
 * - `request_timeout`: the client gave up waiting for a response.
 * - `invalid_response`: the server responded, but the body did not match
 *   the expected envelope shape (not JSON, missing `data`/`error`, ...).
 * - `api_error`: the server responded with a well-formed error envelope.
 */
export type ApiClientErrorKind =
  'network_error' | 'request_timeout' | 'invalid_response' | 'api_error';

export interface ApiClientError {
  kind: ApiClientErrorKind;
  message: string;
  /** HTTP status code, when one was received (only set for `api_error`). */
  status?: number;
  /** Machine-readable error code from the envelope (only set for `api_error`). */
  code?: string;
  /** Field -> messages map, present only for 422 validation errors. */
  details?: Record<string, string[]>;
}

export type ApiResult<T> = { ok: true; data: T } | { ok: false; error: ApiClientError };
