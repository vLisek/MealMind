<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

class ThrottleAuthRequests
{
    public function __construct(
        private readonly ThrottleRequests $throttle
    ) {}

    public function handle(
        Request $request,
        Closure $next,
        string $limiter
    ): Response {
        return $this->throttle->handle(
            $request,
            $next,
            $limiter
        );
    }
}
