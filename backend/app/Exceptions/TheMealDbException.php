<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;
use Throwable;

/**
 * A failed TheMealDB operation (#52) with a safe, machine-readable code and a
 * "retryable" flag. The message is safe to show: it never carries the request
 * URL (which contains the API key) or the upstream body.
 */
class TheMealDbException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly bool $retryable = false,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function invalidData(string $message): self
    {
        return new self($message, 'invalid_source_data');
    }

    /** Rendering for the synchronous search endpoint. */
    public function render(): JsonResponse
    {
        $status = match ($this->errorCode) {
            'upstream_unavailable' => 503,
            'upstream_timeout' => 504,
            default => 502,
        };

        return response()->json([
            'error' => [
                'code' => $status === 502 ? 'upstream_error' : $this->errorCode,
                'message' => $this->getMessage(),
            ],
        ], $status)->header('Cache-Control', 'no-store');
    }
}
