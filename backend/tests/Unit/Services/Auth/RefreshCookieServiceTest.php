<?php

namespace Tests\Unit\Services\Auth;

use App\Models\AuthSession;
use App\Services\Auth\RefreshCookieService;
use App\Services\Auth\RefreshTokenService;
use Tests\TestCase;

class RefreshCookieServiceTest extends TestCase
{
    public function test_local_cookie_has_expected_attributes(): void
    {
        $this->app->instance('env', 'local');

        $session = (new AuthSession)->forceFill([
            'expires_at' => now()->addSeconds(91)->startOfSecond(),
        ]);

        $token = app(RefreshTokenService::class)->generate();

        $cookie = app(RefreshCookieService::class)->create(
            $token,
            $session
        );

        $this->assertSame('mealmind_refresh', $cookie->getName());
        $this->assertSame($token, $cookie->getValue());
        $this->assertSame('/api/auth', $cookie->getPath());
        $this->assertNull($cookie->getDomain());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertFalse($cookie->isSecure());
        $this->assertSame('lax', $cookie->getSameSite());

        $this->assertSame(
            $session->expires_at->getTimestamp(),
            $cookie->getExpiresTime()
        );

        $this->assertLessThanOrEqual(
            91,
            $cookie->getMaxAge()
        );
    }

    public function test_production_cookie_requires_secure_connection(): void
    {
        $this->app->instance('env', 'production');

        $session = (new AuthSession)->forceFill([
            'expires_at' => now()->addDays(7)->startOfSecond(),
        ]);

        $cookie = app(RefreshCookieService::class)->create(
            app(RefreshTokenService::class)->generate(),
            $session
        );

        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertNull($cookie->getDomain());
    }

    public function test_clearing_cookie_preserves_its_scope(): void
    {
        $this->app->instance('env', 'production');

        $cookie = app(RefreshCookieService::class)->clear();

        $this->assertSame('mealmind_refresh', $cookie->getName());
        $this->assertSame('/api/auth', $cookie->getPath());
        $this->assertNull($cookie->getDomain());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertSame(0, $cookie->getMaxAge());

        $this->assertLessThan(
            time(),
            $cookie->getExpiresTime()
        );
    }
}
