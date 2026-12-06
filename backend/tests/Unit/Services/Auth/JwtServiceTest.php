<?php

namespace Tests\Unit\Services\Auth;

use App\Exceptions\Auth\InvalidAccessToken;
use App\Models\AuthSession;
use App\Services\Auth\JwtService;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class JwtServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Test-only signing key, independent of the local environment.
        config([
            'security.jwt.secret' => str_repeat('ab', 32),
            'security.jwt.access_ttl_seconds' => 900,
        ]);

        $this->travelTo(now()->startOfSecond());
    }

    private function makeSession(): AuthSession
    {
        return (new AuthSession)->forceFill([
            'id' => (string) Str::uuid(),
            'user_id' => 42,
            'auth_version' => 0,
            'created_at' => now(),
            'expires_at' => now()->addDays(7),
        ]);
    }

    public function test_access_token_can_be_issued_and_validated(): void
    {
        $service = new JwtService;
        $session = $this->makeSession();

        $issued = $service->issue($session);
        $claims = $service->validate($issued['access_token']);

        $this->assertSame(900, $issued['expires_in']);
        $this->assertSame(42, $claims['user_id']);
        $this->assertSame($session->id, $claims['session_id']);
        $this->assertTrue(Str::isUuid($claims['token_id']));
        $this->assertSame(
            now()->addMinutes(15)->timestamp,
            $claims['expires_at']->getTimestamp()
        );
    }

    public function test_token_cannot_outlive_its_session(): void
    {
        $service = new JwtService;

        $session = $this->makeSession()->forceFill([
            'expires_at' => now()->addSeconds(30),
        ]);

        $issued = $service->issue($session);

        $this->assertSame(30, $issued['expires_in']);
    }

    public function test_expired_token_is_rejected(): void
    {
        $service = new JwtService;
        $issued = $service->issue($this->makeSession());

        $this->travel(15)->minutes();

        $this->expectException(InvalidAccessToken::class);
        $this->expectExceptionMessage(
            'The access token has expired.'
        );

        $service->validate($issued['access_token']);
    }

    public function test_token_signed_with_wrong_key_is_rejected(): void
    {
        $issued = (new JwtService)->issue($this->makeSession());

        config([
            'security.jwt.secret' => str_repeat('cd', 32),
        ]);

        $this->expectException(InvalidAccessToken::class);

        (new JwtService)->validate($issued['access_token']);
    }

    public function test_malformed_token_is_rejected(): void
    {
        $this->expectException(InvalidAccessToken::class);

        (new JwtService)->validate('invalid-token');
    }

    public function test_missing_signing_key_is_rejected(): void
    {
        config(['security.jwt.secret' => null]);

        $this->expectException(LogicException::class);

        new JwtService;
    }

    public function test_excessive_token_ttl_is_rejected(): void
    {
        config(['security.jwt.access_ttl_seconds' => 901]);

        $this->expectException(LogicException::class);

        new JwtService;
    }

    public function test_revoked_session_cannot_issue_token(): void
    {
        $session = $this->makeSession()->forceFill([
            'revoked_at' => now(),
            'revocation_reason' => 'logout',
        ]);

        $this->expectException(LogicException::class);

        (new JwtService)->issue($session);
    }
}
