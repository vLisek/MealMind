<?php

namespace Tests\Unit\Services;

use App\Exceptions\PythonServiceException;
use App\Services\PythonServiceClient;
use GuzzleHttp\Exception\ConnectException as GuzzleConnectException;
use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Exception\ResponseTimeoutException;
use GuzzleHttp\Psr7\Request as GuzzlePsrRequest;
use GuzzleHttp\Psr7\Response as GuzzlePsrResponse;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PythonServiceClientTest extends TestCase
{
    public function test_echo_sends_the_exact_url_method_and_payload(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Hello'], 200)]);
        Http::preventStrayRequests();

        (new PythonServiceClient)->echo('Hello');

        Http::assertSent(function (Request $request) {
            return $request->url() === rtrim((string) config('services.python.url'), '/').'/echo'
                && $request->method() === 'POST'
                && $request->data() === ['message' => 'Hello']
                && $request->hasHeader('Accept', 'application/json')
                && $request->hasHeader('Content-Type', 'application/json');
        });
    }

    public function test_echo_returns_the_message_from_a_successful_response(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Hi there'], 200)]);

        $result = (new PythonServiceClient)->echo('Hi there');

        $this->assertSame('Hi there', $result);
    }

    public function test_4xx_response_is_classified_as_non_retryable_upstream_error(): void
    {
        Http::fake(['*' => Http::response(['error' => 'Validation Error', 'detail' => []], 422)]);

        try {
            (new PythonServiceClient)->echo('x');
            $this->fail('Expected a PythonServiceException.');
        } catch (PythonServiceException $e) {
            $this->assertSame('upstream_error', $e->errorCode);
            $this->assertFalse($e->retryable);
        }
    }

    public function test_5xx_response_is_classified_as_retryable_upstream_error(): void
    {
        Http::fake(['*' => Http::response('Internal Server Error', 500)]);

        try {
            (new PythonServiceClient)->echo('x');
            $this->fail('Expected a PythonServiceException.');
        } catch (PythonServiceException $e) {
            $this->assertSame('upstream_error', $e->errorCode);
            $this->assertTrue($e->retryable);
        }
    }

    public function test_unexpected_2xx_status_is_classified_as_non_retryable_upstream_error(): void
    {
        // The contract only ever promises 200 for this endpoint.
        Http::fake(['*' => Http::response(['message' => 'Hi'], 204)]);

        try {
            (new PythonServiceClient)->echo('x');
            $this->fail('Expected a PythonServiceException.');
        } catch (PythonServiceException $e) {
            $this->assertSame('upstream_error', $e->errorCode);
            $this->assertFalse($e->retryable);
        }
    }

    public function test_malformed_json_body_is_classified_as_non_retryable_upstream_error(): void
    {
        Http::fake(['*' => Http::response('not json', 200, ['Content-Type' => 'application/json'])]);

        try {
            (new PythonServiceClient)->echo('x');
            $this->fail('Expected a PythonServiceException.');
        } catch (PythonServiceException $e) {
            $this->assertSame('upstream_error', $e->errorCode);
            $this->assertFalse($e->retryable);
        }
    }

    public function test_response_missing_the_message_field_is_classified_as_non_retryable_upstream_error(): void
    {
        Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);

        try {
            (new PythonServiceClient)->echo('x');
            $this->fail('Expected a PythonServiceException.');
        } catch (PythonServiceException $e) {
            $this->assertSame('upstream_error', $e->errorCode);
            $this->assertFalse($e->retryable);
        }
    }

    public function test_response_with_non_string_message_is_classified_as_non_retryable_upstream_error(): void
    {
        Http::fake(['*' => Http::response(['message' => 123], 200)]);

        try {
            (new PythonServiceClient)->echo('x');
            $this->fail('Expected a PythonServiceException.');
        } catch (PythonServiceException $e) {
            $this->assertSame('upstream_error', $e->errorCode);
            $this->assertFalse($e->retryable);
        }
    }

    public function test_generic_connection_failure_is_classified_as_retryable_upstream_unavailable(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        try {
            (new PythonServiceClient)->echo('x');
            $this->fail('Expected a PythonServiceException.');
        } catch (PythonServiceException $e) {
            $this->assertSame('upstream_unavailable', $e->errorCode);
            $this->assertTrue($e->retryable);
        }
    }

    public function test_connect_timeout_is_classified_as_retryable_upstream_timeout(): void
    {
        // The TCP connection itself never completed within connectTimeout().
        Http::fake(['*' => function () {
            throw new ConnectTimeoutException(
                'Connection timed out',
                new GuzzlePsrRequest('POST', 'http://python-service:8000/echo'),
            );
        }]);

        try {
            (new PythonServiceClient)->echo('x');
            $this->fail('Expected a PythonServiceException.');
        } catch (PythonServiceException $e) {
            $this->assertSame('upstream_timeout', $e->errorCode);
            $this->assertTrue($e->retryable);
        }
    }

    public function test_network_timeout_before_headers_is_classified_as_retryable_upstream_timeout(): void
    {
        // Connected successfully, but no response headers arrived before
        // the overall timeout() elapsed.
        Http::fake(['*' => function () {
            throw new NetworkTimeoutException(
                'Timed out waiting for a response',
                new GuzzlePsrRequest('POST', 'http://python-service:8000/echo'),
            );
        }]);

        try {
            (new PythonServiceClient)->echo('x');
            $this->fail('Expected a PythonServiceException.');
        } catch (PythonServiceException $e) {
            $this->assertSame('upstream_timeout', $e->errorCode);
            $this->assertTrue($e->retryable);
        }
    }

    public function test_response_timeout_after_headers_is_classified_as_retryable_upstream_timeout(): void
    {
        // Headers arrived, but the body did not finish within timeout().
        Http::fake(['*' => function () {
            throw new ResponseTimeoutException(
                'Timed out reading the response body',
                new GuzzlePsrRequest('POST', 'http://python-service:8000/echo'),
                new GuzzlePsrResponse(200),
            );
        }]);

        try {
            (new PythonServiceClient)->echo('x');
            $this->fail('Expected a PythonServiceException.');
        } catch (PythonServiceException $e) {
            $this->assertSame('upstream_timeout', $e->errorCode);
            $this->assertTrue($e->retryable);
        }
    }

    public function test_connect_exception_without_a_timeout_falls_back_to_upstream_unavailable(): void
    {
        // Anything that isn't recognisably a timeout (connection refused,
        // DNS failure, ...) is classified as "unavailable" rather than
        // guessed to be a timeout.
        Http::fake(['*' => function () {
            throw new GuzzleConnectException(
                'Connection refused',
                new GuzzlePsrRequest('POST', 'http://python-service:8000/echo'),
            );
        }]);

        try {
            (new PythonServiceClient)->echo('x');
            $this->fail('Expected a PythonServiceException.');
        } catch (PythonServiceException $e) {
            $this->assertSame('upstream_unavailable', $e->errorCode);
            $this->assertTrue($e->retryable);
        }
    }
}
