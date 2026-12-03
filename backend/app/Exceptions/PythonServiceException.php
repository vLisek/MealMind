<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Thrown by PythonServiceClient when a call to the Python service fails.
 *
 * Carries a safe, machine-readable error code (matching the upstream_*
 * codes documented in docs/service-communication.md) and a "retryable"
 * flag, so RunEchoTask never needs to inspect HTTP status codes or Guzzle
 * exception types itself - it only asks whether this specific failure is
 * worth retrying.
 */
class PythonServiceException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly bool $retryable,
        ?Throwable $previous = null,
    ) {
        // Note: deliberately named "errorCode", not "code" - PHP's built-in
        // Exception class already declares a non-readonly "code" property,
        // and redeclaring it as readonly here is a fatal error.
        parent::__construct($message, 0, $previous);
    }
}
