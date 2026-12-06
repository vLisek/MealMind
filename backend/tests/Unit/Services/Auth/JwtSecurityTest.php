<?php

namespace Tests\Unit\Services\Auth;

use App\Exceptions\Auth\InvalidAccessToken;
use App\Models\AuthSession;
use App\Services\Auth\JwtService;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class JwtSecurityTest extends TestCase
{
    private const NOW = 1796515200;

    private const SESSION_ID = '123e4567-e89b-42d3-a456-426614174000';

    private const TOKEN_ID = '123e4567-e89b-42d3-a456-426614174001';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'security.jwt.secret' => str_repeat('ab', 32),
            'security.jwt.access_ttl_seconds' => 900,
        ]);

        $this->travelTo(
            now()->setTimestamp(self::NOW)->startOfSecond()
        );
    }

    private function validClaims(): array
    {
        return [
            'iss' => 'mealmind',
            'aud' => ['mealmind-api'],
            'sub' => '42',
            'sid' => self::SESSION_ID,
            'jti' => self::TOKEN_ID,
            'iat' => self::NOW,
            'nbf' => self::NOW,
            'exp' => self::NOW + 900,
        ];
    }

    private function encode(string $value): string
    {
        return rtrim(
            strtr(base64_encode($value), '+/', '-_'),
            '='
        );
    }

    private function signedToken(
        array $claims,
        array $headers = [
            'alg' => 'HS256',
            'typ' => 'at+jwt',
        ]
    ): string {
        $header = $this->encode(
            json_encode($headers, JSON_THROW_ON_ERROR)
        );

        $payload = $this->encode(
            json_encode($claims, JSON_THROW_ON_ERROR)
        );

        $signature = hash_hmac(
            'sha256',
            $header.'.'.$payload,
            hex2bin(str_repeat('ab', 32)),
            true
        );

        return $header.'.'.$payload.'.'.$this->encode($signature);
    }

    private function assertInvalidToken(string $token): void
    {
        try {
            app(JwtService::class)->validate($token);
        } catch (InvalidAccessToken $exception) {
            $this->assertSame(
                'invalid_token',
                $exception->errorCode
            );

            return;
        }

        $this->fail('Expected the access token to be rejected.');
    }

    public function test_independently_signed_valid_token_is_accepted(): void
    {
        $token = $this->signedToken($this->validClaims());

        $claims = app(JwtService::class)->validate($token);

        $this->assertSame(42, $claims['user_id']);

        $this->assertSame(
            self::SESSION_ID,
            $claims['session_id']
        );

        $this->assertSame(
            self::TOKEN_ID,
            $claims['token_id']
        );

        $this->assertSame(
            self::NOW + 900,
            $claims['expires_at']->getTimestamp()
        );
    }

    public static function requiredClaims(): array
    {
        return [
            'issuer' => ['iss'],
            'audience' => ['aud'],
            'subject' => ['sub'],
            'session id' => ['sid'],
            'token id' => ['jti'],
            'issued at' => ['iat'],
            'not before' => ['nbf'],
            'expiration' => ['exp'],
        ];
    }

    #[DataProvider('requiredClaims')]
    public function test_token_with_missing_claim_is_rejected(
        string $claim
    ): void {
        $claims = $this->validClaims();

        unset($claims[$claim]);

        $this->assertInvalidToken(
            $this->signedToken($claims)
        );
    }

    public static function invalidClaims(): array
    {
        return [
            'wrong issuer' => [
                ['iss' => 'another-application'],
            ],
            'wrong audience' => [
                ['aud' => ['another-api']],
            ],
            'numeric subject' => [
                ['sub' => 42],
            ],
            'subject with leading zero' => [
                ['sub' => '042'],
            ],
            'zero subject' => [
                ['sub' => '0'],
            ],
            'subject integer overflow' => [
                ['sub' => '9223372036854775808'],
            ],
            'invalid session uuid' => [
                ['sid' => 'invalid-session-id'],
            ],
            'invalid token uuid' => [
                ['jti' => 'invalid-token-id'],
            ],
            'future issued at' => [
                [
                    'iat' => self::NOW + 60,
                    'nbf' => self::NOW + 60,
                ],
            ],
            'future not before' => [
                ['nbf' => self::NOW + 60],
            ],
            'not before precedes issuance' => [
                ['nbf' => self::NOW - 60],
            ],
            'expiration equals not before' => [
                ['exp' => self::NOW],
            ],
            'excessive token lifetime' => [
                ['exp' => self::NOW + 901],
            ],
            'non numeric expiration' => [
                ['exp' => 'not-a-timestamp'],
            ],
            'null expiration' => [
                ['exp' => null],
            ],
        ];
    }

    #[DataProvider('invalidClaims')]
    public function test_token_with_invalid_claim_is_rejected(
        array $overrides
    ): void {
        $claims = array_replace(
            $this->validClaims(),
            $overrides
        );

        $this->assertInvalidToken(
            $this->signedToken($claims)
        );
    }

    public static function invalidHeaders(): array
    {
        return [
            'wrong token type' => [
                ['alg' => 'HS256', 'typ' => 'JWT'],
            ],
            'missing token type' => [
                ['alg' => 'HS256'],
            ],
            'wrong algorithm' => [
                ['alg' => 'HS512', 'typ' => 'at+jwt'],
            ],
            'none algorithm' => [
                ['alg' => 'none', 'typ' => 'at+jwt'],
            ],
            'missing algorithm' => [
                ['typ' => 'at+jwt'],
            ],
        ];
    }

    #[DataProvider('invalidHeaders')]
    public function test_token_with_invalid_header_is_rejected(
        array $headers
    ): void {
        $this->assertInvalidToken(
            $this->signedToken(
                $this->validClaims(),
                $headers
            )
        );
    }

    public function test_modified_payload_invalidates_signature(): void
    {
        $claims = $this->validClaims();

        $token = $this->signedToken($claims);

        [$header, $payload, $signature] = explode('.', $token);

        $claims['sub'] = '999';

        $modifiedPayload = $this->encode(
            json_encode($claims, JSON_THROW_ON_ERROR)
        );

        $modifiedToken = $header.'.'.$modifiedPayload.'.'.$signature;

        $this->assertInvalidToken($modifiedToken);
    }

    public function test_oversized_token_is_rejected(): void
    {
        $claims = $this->validClaims();

        $claims['padding'] = str_repeat('a', 4096);

        $token = $this->signedToken($claims);

        $this->assertGreaterThan(4096, strlen($token));

        $this->assertInvalidToken($token);
    }

    public function test_expired_session_cannot_issue_token(): void
    {
        $session = (new AuthSession)->forceFill([
            'id' => (string) Str::uuid(),
            'user_id' => 42,
            'auth_version' => 0,
            'created_at' => now()->subDays(7),
            'expires_at' => now(),
        ]);

        $this->expectException(LogicException::class);

        app(JwtService::class)->issue($session);
    }
}
