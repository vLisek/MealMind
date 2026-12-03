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

  it('classifies a request that times out before any response as a timeout', async () => {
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

  it('classifies a request that times out while the body is still being read as a timeout', async () => {
    // Regression test: headers arrive immediately (fetch() resolves), but
    // the body stream stalls. The timeout must still apply to reading the
    // body, not just to waiting for the initial response.
    vi.useFakeTimers();

    const fetchMock = vi.fn((_url: string, init?: RequestInit) => {
      return Promise.resolve({
        status: 200,
        text: () =>
          new Promise<string>((_resolve, reject) => {
            init?.signal?.addEventListener('abort', () => {
              reject(new DOMException('The operation was aborted.', 'AbortError'));
            });
          }),
      } as unknown as Response);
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

  it('returns request_aborted immediately for an already-aborted signal, without calling fetch', async () => {
    const fetchMock = vi.fn();
    vi.stubGlobal('fetch', fetchMock);

    const controller = new AbortController();
    controller.abort();

    const result = await getStatus({ signal: controller.signal });

    expect(result).toEqual({
      ok: false,
      error: { kind: 'request_aborted', message: 'Request was aborted before it started.' },
    });
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it('classifies an externally aborted in-flight request as request_aborted, not a timeout', async () => {
    const fetchMock = vi.fn((_url: string, init?: RequestInit) => {
      return new Promise((_resolve, reject) => {
        init?.signal?.addEventListener('abort', () => {
          reject(new DOMException('The operation was aborted.', 'AbortError'));
        });
      });
    });
    vi.stubGlobal('fetch', fetchMock);

    const controller = new AbortController();
    const resultPromise = getStatus({ signal: controller.signal, timeoutMs: 60_000 });

    controller.abort();

    const result = await resultPromise;

    expect(result).toEqual({
      ok: false,
      error: { kind: 'request_aborted', message: 'Request was aborted.' },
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

  it('classifies "data": null as invalid rather than throwing or passing it through', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(jsonResponse({ data: null })));

    const result = await getStatus();

    expect(result).toEqual({
      ok: false,
      error: {
        kind: 'invalid_response',
        message: 'The server response "data" did not match the expected shape.',
        status: 200,
      },
    });
  });

  it('classifies an empty "data" object as invalid for the status endpoint', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(jsonResponse({ data: {} })));

    const result = await getStatus();

    expect(result.ok).toBe(false);
    if (!result.ok) {
      expect(result.error.kind).toBe('invalid_response');
    }
  });

  it('classifies a non-string "status" field as invalid for the status endpoint', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(jsonResponse({ data: { status: 123 } })));

    const result = await getStatus();

    expect(result.ok).toBe(false);
    if (!result.ok) {
      expect(result.error.kind).toBe('invalid_response');
    }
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
