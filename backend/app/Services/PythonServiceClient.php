<?php

namespace App\Services;

use App\Exceptions\PythonServiceException;
use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Exception\ResponseTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Thin HTTP client for the internal Python service.
 *
 * Only ever called from the backend / queue-worker (RunEchoTask) - never
 * exposed directly to the frontend as a proxy, and the caller never gets
 * to choose the URL. Every failure is translated into a
 * PythonServiceException carrying a safe error code and a "retryable"
 * flag; callers never need to inspect HTTP status codes or Guzzle
 * exception types themselves.
 */
class PythonServiceClient
{
    /**
     * Call the demo POST /echo endpoint and return the echoed message.
     *
     * @throws PythonServiceException
     */
    public function echo(string $message): string
    {
        try {
            $response = $this->pendingRequest()->post('/echo', ['message' => $message]);
        } catch (ConnectionException $e) {
            throw $this->classifyConnectionException($e);
        }

        $status = $response->status();

        if ($status >= 500) {
            throw new PythonServiceException(
                "The Python service returned HTTP {$status}.",
                'upstream_error',
                retryable: true,
            );
        }

        if ($status !== 200) {
            // Covers 4xx (client-side mistake - retrying would just repeat
            // it) and any other unexpected 2xx/3xx status: the contract
            // only ever promises 200 for this endpoint, so anything else
            // is treated as a broken contract, not a transient failure.
            throw new PythonServiceException(
                "The Python service returned an unexpected HTTP {$status}.",
                'upstream_error',
                retryable: false,
            );
        }

        $data = $response->json();

        if (! is_array($data) || ! isset($data['message']) || ! is_string($data['message'])) {
            throw new PythonServiceException(
                'The Python service returned an unexpected response shape.',
                'upstream_error',
                retryable: false,
            );
        }

        return $data['message'];
    }

    private function pendingRequest(): PendingRequest
    {
        return Http::baseUrl(config('services.python.url'))
            ->acceptJson()
            ->asJson()
            ->connectTimeout(config('services.python.connect_timeout'))
            ->timeout(config('services.python.timeout'))
            // The Python service's base URL is a fixed internal address,
            // never user input, so there is nothing legitimate a redirect
            // could point to - following one would only mask a
            // misconfiguration.
            ->withOptions(['allow_redirects' => false]);
    }

    /**
     * Laravel wraps every low-level Guzzle transfer failure (connection
     * refused, DNS failure, timeout, a transfer that dies mid-response,
     * ...) in the same Illuminate\Http\Client\ConnectionException,
     * discarding the original exception's type information except as
     * ->getPrevious(). Guzzle 8 gives each failure its own class rather
     * than a generic errno, so the wrapped exception's *type* (not its
     * message text, which is not a stable contract) is what tells a
     * timeout apart from every other transport failure:
     *
     * - ConnectTimeoutException: the TCP connection itself timed out.
     * - NetworkTimeoutException: connected, but no response headers
     *   arrived before the timeout.
     * - ResponseTimeoutException: headers arrived, but the response body
     *   did not finish within the timeout.
     *
     * All three count as "upstream_timeout" for our purposes - the caller
     * only needs to know whether this was a timeout or some other way of
     * being unreachable, not which phase of the request it happened in.
     * Anything else (connection refused, DNS failure, a transfer that
     * failed for a reason other than time) is classified as "unavailable"
     * rather than guessed to be a timeout.
     */
    private function classifyConnectionException(ConnectionException $e): PythonServiceException
    {
        $previous = $e->getPrevious();

        $isTimeout = $previous instanceof ConnectTimeoutException
            || $previous instanceof NetworkTimeoutException
            || $previous instanceof ResponseTimeoutException;

        if ($isTimeout) {
            return new PythonServiceException(
                'The Python service did not respond in time.',
                'upstream_timeout',
                retryable: true,
                previous: $e,
            );
        }

        return new PythonServiceException(
            'The Python service is unavailable.',
            'upstream_unavailable',
            retryable: true,
            previous: $e,
        );
    }
}
