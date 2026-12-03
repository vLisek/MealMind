import { afterEach, describe, expect, it, vi } from 'vitest';
import { getStatus } from './apiClient';

afterEach(() => {
  vi.unstubAllGlobals();
  vi.useRealTimers();
});

function jsonResponse(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

describe('apiClient: getStatus', () => {
  it('sends a GET request with an Accept header to the status endpoint', async () => {
    const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ data: { status: 'ok' } }));
    vi.stubGlobal('fetch', fetchMock);

    await getStatus();

    expect(fetchMock).toHaveBeenCalledTimes(1);
    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];
    expect(url).toMatch(/\/status$/);
    expect(init.method).toBe('GET');
    expect((init.headers as Record<string, string>).Accept).toBe('application/json');
  });

  it('returns the unwrapped data on a successful response', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(jsonResponse({ data: { status: 'ok' } })));

    const result = await getStatus();

    expect(result).toEqual({ ok: true, data: { status: 'ok' } });
  });

  it('classifies a well-formed error envelope as an api_error', async () => {
    vi.stubGlobal(
      'fetch',
      vi
        .fn()
        .mockResolvedValue(
          jsonResponse({ error: { code: 'not_found', message: 'Nie znaleziono.' } }, 404),
        ),
    );

    const result = await getStatus();

    expect(result).toEqual({
      ok: false,
      error: { kind: 'api_error', status: 404, code: 'not_found', message: 'Nie znaleziono.' },
    });
  });

  it('includes field-level details for 422 validation errors', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue(
        jsonResponse(
          {
            error: {
              code: 'validation_failed',
              message: 'Dane są nieprawidłowe.',
              details: { name: ['To pole jest wymagane.'] },
            },
          },
          422,
        ),
      ),
    );

    const result = await getStatus();

    expect(result.ok).toBe(false);
    if (!result.ok) {
      expect(result.error.kind).toBe('api_error');
      expect(result.error.details).toEqual({ name: ['To pole jest wymagane.'] });
    }
  });

  it('classifies a rejected fetch as a network error', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('Failed to fetch')));

    const result = await getStatus();

    expect(result).toEqual({
      ok: false,
      error: { kind: 'network_error', message: 'Failed to fetch' },
    });
  });

  it('classifies an aborted request as a timeout', async () => {
    vi.useFakeTimers();

    const fetchMock = vi.fn((_url: string, init?: RequestInit) => {
      return new Promise((_resolve, reject) => {
        init?.signal?.addEventListener('abort', () => {
          reject(new DOMException('The operation was aborted.', 'AbortError'));
        });
      });
    });
    vi.stubGlobal('fetch', fetchMock);

    const resultPromise = getStatus({ timeoutMs: 5000 });

    await vi.advanceTimersByTimeAsync(5000);

    const result = await resultPromise;

    expect(result).toEqual({
      ok: false,
      error: { kind: 'request_timeout', message: 'Request timed out after 5000ms.' },
    });
  });

  it('classifies a non-JSON body as an invalid response', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue(
        new Response('<html>not json</html>', {
          status: 200,
          headers: { 'Content-Type': 'text/html' },
        }),
      ),
    );

    const result = await getStatus();

    expect(result).toEqual({
      ok: false,
      error: {
        kind: 'invalid_response',
        message: 'The server response was not valid JSON.',
        status: 200,
      },
    });
  });

  it('classifies a 200 response missing the "data" envelope as invalid', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(jsonResponse({ status: 'ok' })));

    const result = await getStatus();

    expect(result).toEqual({
      ok: false,
      error: {
        kind: 'invalid_response',
        message: 'The server response did not match the expected "data" envelope.',
        status: 200,
      },
    });
  });

  it('classifies a non-2xx response missing the "error" envelope as invalid', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue(jsonResponse({ message: 'Something went wrong' }, 500)),
    );

    const result = await getStatus();

    expect(result).toEqual({
      ok: false,
      error: {
        kind: 'invalid_response',
        message: 'The server returned an error but it did not match the expected envelope.',
        status: 500,
      },
    });
  });
});
