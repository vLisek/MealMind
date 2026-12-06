<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Services\Auth\AuthSessionService;

/**
 * Helpers for tests that call protected API endpoints with a real access
 * JWT (issued through the same service the login endpoint uses).
 */
trait AuthenticatesWithJwt
{
    protected function configureJwt(): void
    {
        config([
            'security.jwt.secret' => str_repeat('ab', 32),
            'security.jwt.access_ttl_seconds' => 900,
            'security.session.ttl_seconds' => 604800,
        ]);
    }

    /**
     * @return array{Authorization: string}
     */
    protected function bearer(User $user): array
    {
        $issued = app(AuthSessionService::class)->create($user);

        return ['Authorization' => 'Bearer '.$issued['access_token']];
    }
}
