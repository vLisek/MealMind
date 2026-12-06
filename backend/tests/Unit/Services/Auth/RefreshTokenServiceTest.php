<?php

namespace Tests\Unit\Services\Auth;

use App\Services\Auth\RefreshTokenService;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class RefreshTokenServiceTest extends TestCase
{
    public function test_generated_token_has_valid_format(): void
    {
        $service = new RefreshTokenService;

        $token = $service->generate();

        $this->assertSame(43, strlen($token));

        $this->assertMatchesRegularExpression(
            '/^[A-Za-z0-9_-]{43}$/D',
            $token
        );

        $this->assertTrue($service->isValidFormat($token));

        $decoded = base64_decode(
            strtr($token, '-_', '+/').'=',
            true
        );

        $this->assertNotFalse($decoded);
        $this->assertSame(32, strlen($decoded));
    }

    public function test_generated_tokens_are_distinct(): void
    {
        $service = new RefreshTokenService;

        $tokens = [];

        for ($i = 0; $i < 100; $i++) {
            $tokens[] = $service->generate();
        }

        $this->assertCount(100, array_unique($tokens));
    }

    public function test_token_is_hashed_using_sha256(): void
    {
        $service = new RefreshTokenService;

        $token = $service->generate();
        $hash = $service->hash($token);

        $this->assertSame(64, strlen($hash));

        $this->assertMatchesRegularExpression(
            '/^[a-f0-9]{64}$/D',
            $hash
        );

        $this->assertSame(hash('sha256', $token), $hash);
        $this->assertSame($hash, $service->hash($token));
        $this->assertNotSame($token, $hash);
    }

    public function test_invalid_token_formats_are_rejected(): void
    {
        $service = new RefreshTokenService;

        $valid = $service->generate();

        $invalidTokens = [
            '',
            'invalid-token',
            str_repeat('A', 42),
            str_repeat('A', 44),
            str_repeat('+', 43),
            str_repeat('/', 43),
            str_repeat('=', 43),
            str_repeat('A', 42).'B',
            $valid.'=',
            $valid."\n",
            ' '.$valid,
            $valid.' ',
        ];

        foreach ($invalidTokens as $token) {
            $this->assertFalse(
                $service->isValidFormat($token)
            );
        }
    }

    public function test_hashing_invalid_token_is_rejected(): void
    {
        $service = new RefreshTokenService;

        $this->expectException(InvalidArgumentException::class);

        $service->hash('invalid-token');
    }

    public function test_invalid_token_length_configuration_is_rejected(): void
    {
        config([
            'security.refresh_token.bytes' => 16,
        ]);

        $this->expectException(LogicException::class);

        new RefreshTokenService;
    }

    public function test_invalid_hash_algorithm_configuration_is_rejected(): void
    {
        config([
            'security.refresh_token.hash_algorithm' => 'md5',
        ]);

        $this->expectException(LogicException::class);

        new RefreshTokenService;
    }
}
