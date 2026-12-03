import type {
  ApiClientError,
  ApiErrorEnvelope,
  ApiResult,
  ApiSuccessEnvelope,
  CreateTaskPayload,
  TaskErrorPayload,
  TaskPayload,
  TaskStatus,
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

function buildUrl(path: string): string {
  return `${API_BASE_URL}${path.startsWith('/') ? path : `/${path}`}`;
}

function isPlainObject(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function isApiSuccessEnvelope(value: unknown): value is ApiSuccessEnvelope<unknown> {
  return isPlainObject(value) && 'data' in value;
}

function isApiErrorEnvelope(value: unknown): value is ApiErrorEnvelope {
  if (!isPlainObject(value) || !isPlainObject(value.error)) {
    return false;
  }

  const error = value.error;

  return typeof error.code === 'string' && typeof error.message === 'string';
}

interface RequestOptions<T> {
  method?: 'GET' | 'POST';
  body?: unknown;
  timeoutMs?: number;
  signal?: AbortSignal;
  /**
   * Validates the unwrapped `data` payload for this specific call. When
   * provided, a 2xx response whose `data` does not pass is treated as
   * `invalid_response` instead of being handed to the caller as-is - the
   * presence of a `data` key alone does not guarantee its contents are
   * actually usable (e.g. `{"data": null}` or `{"data": {}}`).
   */
  validateData?: (value: unknown) => value is T;
}

/**
 * Calls the backend API and classifies the outcome into a result the UI can
 * branch on directly, without inspecting fetch internals.
 *
 * There is intentionally no automatic retry here (not even for network
 * errors or timeouts): retrying a POST silently could duplicate a
 * non-idempotent action. Callers decide if and when to retry.
 *
 * The request timeout and the optional external `signal` both cover the
 * full lifecycle of the request, including reading the response body - a
 * slow or stalled body stream (headers already received) still counts
 * against the timeout, it does not get a free pass once headers arrive.
 */
async function apiFetch<T>(path: string, options: RequestOptions<T> = {}): Promise<ApiResult<T>> {
  const { method = 'GET', body, timeoutMs = DEFAULT_TIMEOUT_MS, signal, validateData } = options;

  // An already-aborted signal will never fire its "abort" event again (the
  // event fires once, at the moment abort() was called), so this has to be
  // checked up front rather than relying on the listener below.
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

  let response: Response;

  try {
    response = await fetch(buildUrl(path), {
      method,
      headers: {
        Accept: 'application/json',
        ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
      },
      body: body !== undefined ? JSON.stringify(body) : undefined,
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

  let parsedBody: unknown;

  try {
    // Still covered by the same controller/timeout: a response whose
    // headers arrived but whose body stalls or never completes must not
    // hang past the timeout either.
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
      },
    };
  }

  return {
    ok: false,
    error: {
      kind: 'api_error',
      message: parsedBody.error.message,
      status: response.status,
      code: parsedBody.error.code,
      details: parsedBody.error.details,
    },
  };
}

export interface StatusPayload {
  status: string;
}

function isStatusPayload(value: unknown): value is StatusPayload {
  return isPlainObject(value) && typeof value.status === 'string' && value.status.length > 0;
}

/** Demo call used to verify frontend <-> backend connectivity end to end. */
export function getStatus(options?: Pick<RequestOptions<StatusPayload>, 'timeoutMs' | 'signal'>) {
  return apiFetch<StatusPayload>('/status', {
    method: 'GET',
    validateData: isStatusPayload,
    ...options,
  });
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

/** Queues a new demo "echo" task run (#9). Resolves once the server has
 *  accepted and queued it (HTTP 202) - the task itself runs asynchronously,
 *  see {@link getTask}. */
export function createTask(
  message: string,
  options?: Pick<RequestOptions<CreateTaskPayload>, 'timeoutMs' | 'signal'>,
) {
  return apiFetch<CreateTaskPayload>('/tasks', {
    method: 'POST',
    body: { message },
    validateData: isCreateTaskPayload,
    ...options,
  });
}

/** Fetches the current state of a task run created via {@link createTask}. */
export function getTask(
  id: string,
  options?: Pick<RequestOptions<TaskPayload>, 'timeoutMs' | 'signal'>,
) {
  return apiFetch<TaskPayload>(`/tasks/${encodeURIComponent(id)}`, {
    method: 'GET',
    validateData: isTaskPayload,
    ...options,
  });
}

// Exported for testing and for future endpoints to reuse.
export { apiFetch };
