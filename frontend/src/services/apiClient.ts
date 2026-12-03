import type { ApiClientError, ApiErrorEnvelope, ApiResult, ApiSuccessEnvelope } from '../types/api';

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

function isApiSuccessEnvelope<T>(value: unknown): value is ApiSuccessEnvelope<T> {
  return isPlainObject(value) && 'data' in value;
}

function isApiErrorEnvelope(value: unknown): value is ApiErrorEnvelope {
  if (!isPlainObject(value) || !isPlainObject(value.error)) {
    return false;
  }

  const error = value.error;

  return typeof error.code === 'string' && typeof error.message === 'string';
}

interface RequestOptions {
  method?: 'GET' | 'POST';
  body?: unknown;
  timeoutMs?: number;
  signal?: AbortSignal;
}

/**
 * Calls the backend API and classifies the outcome into a result the UI can
 * branch on directly, without inspecting fetch internals.
 *
 * There is intentionally no automatic retry here (not even for network
 * errors or timeouts): retrying a POST silently could duplicate a
 * non-idempotent action. Callers decide if and when to retry.
 */
async function apiFetch<T>(path: string, options: RequestOptions = {}): Promise<ApiResult<T>> {
  const { method = 'GET', body, timeoutMs = DEFAULT_TIMEOUT_MS, signal } = options;

  const timeoutController = new AbortController();
  const timeoutId = setTimeout(() => timeoutController.abort(), timeoutMs);

  // Let an external AbortSignal (e.g. "cancel" or "component unmounted")
  // cancel the request too, alongside our own timeout.
  const onExternalAbort = () => timeoutController.abort();
  signal?.addEventListener('abort', onExternalAbort);

  let response: Response;

  try {
    response = await fetch(buildUrl(path), {
      method,
      headers: {
        Accept: 'application/json',
        ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
      },
      body: body !== undefined ? JSON.stringify(body) : undefined,
      signal: timeoutController.signal,
    });
  } catch (cause) {
    const timedOut = timeoutController.signal.aborted && !signal?.aborted;

    const error: ApiClientError = timedOut
      ? { kind: 'request_timeout', message: `Request timed out after ${timeoutMs}ms.` }
      : {
          kind: 'network_error',
          message: cause instanceof Error ? cause.message : 'Network request failed.',
        };

    return { ok: false, error };
  } finally {
    clearTimeout(timeoutId);
    signal?.removeEventListener('abort', onExternalAbort);
  }

  let parsedBody: unknown;

  try {
    // A 204 (or any body-less) response has nothing to parse.
    const text = await response.text();
    parsedBody = text.length > 0 ? JSON.parse(text) : undefined;
  } catch {
    return {
      ok: false,
      error: {
        kind: 'invalid_response',
        message: 'The server response was not valid JSON.',
        status: response.status,
      },
    };
  }

  if (response.ok) {
    if (!isApiSuccessEnvelope<T>(parsedBody)) {
      return {
        ok: false,
        error: {
          kind: 'invalid_response',
          message: 'The server response did not match the expected "data" envelope.',
          status: response.status,
        },
      };
    }

    return { ok: true, data: parsedBody.data };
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

/** Demo call used to verify frontend <-> backend connectivity end to end. */
export function getStatus(options?: Pick<RequestOptions, 'timeoutMs' | 'signal'>) {
  return apiFetch<StatusPayload>('/status', { method: 'GET', ...options });
}

// Exported for testing and for future endpoints (PR B) to reuse.
export { apiFetch };
