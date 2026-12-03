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
 * - `request_timeout`: the client gave up waiting for a response. Covers the
 *   whole request, including reading the response body, not just waiting
 *   for headers.
 * - `request_aborted`: the caller cancelled the request itself (e.g. a
 *   component unmounted, or the user navigated away mid-poll). Distinct
 *   from `request_timeout` so callers can tell "we gave up" apart from
 *   "this was cancelled on purpose" - relevant once PR B adds status
 *   polling.
 * - `invalid_response`: the server responded, but the body did not match
 *   the expected envelope shape (not JSON, missing `data`/`error`, or a
 *   `data` payload that does not match the expected shape for that call).
 * - `api_error`: the server responded with a well-formed error envelope.
 */
export type ApiClientErrorKind =
  'network_error' | 'request_timeout' | 'request_aborted' | 'invalid_response' | 'api_error';

export interface ApiClientError {
  kind: ApiClientErrorKind;
  message: string;
  /** HTTP status code, when one was received (only set for `api_error`, and
   *  sometimes for `invalid_response` when a status was already known). */
  status?: number;
  /** Machine-readable error code from the envelope (only set for `api_error`). */
  code?: string;
  /** Field -> messages map, present only for 422 validation errors. */
  details?: Record<string, string[]>;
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
