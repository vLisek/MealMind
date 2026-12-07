<?php

namespace Tests\Feature;

use App\Jobs\SendPasswordResetLink;
use App\Models\User;
use App\Services\Auth\AuthSessionService;
use App\Services\Auth\CredentialInvalidationService;
use App\Services\Auth\ForgotPasswordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class PasswordResetSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const FORGOT_ENDPOINT = '/api/auth/forgot-password';

    private const RESET_ENDPOINT = '/api/auth/reset-password';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'security.jwt.secret' => str_repeat('ab', 32),
            'security.jwt.access_ttl_seconds' => 900,
            'security.session.ttl_seconds' => 604800,
        ]);
    }

    private function assertRateLimited(
        TestResponse $response
    ): void {
        $response->assertStatus(429)
            ->assertJsonPath(
                'error.code',
                'too_many_requests'
            )
            ->assertHeader('Retry-After');

        $this->assertGreaterThan(
            0,
            (int) $response->headers->get('Retry-After')
        );
    }

    private function resetPayload(
        string $email,
        string $token
    ): array {
        return [
            'email' => $email,
            'token' => $token,
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ];
    }

    public function test_forgot_password_email_limit_is_shared_across_ips(): void
    {
        Queue::fake();

        for ($i = 1; $i <= 3; $i++) {
            $this->withServerVariables([
                'REMOTE_ADDR' => '192.0.2.'.$i,
            ])->postJson(self::FORGOT_ENDPOINT, [
                'email' => ' TEST@EXAMPLE.COM ',
            ])->assertOk();
        }

        $this->assertRateLimited(
            $this->withServerVariables([
                'REMOTE_ADDR' => '192.0.2.4',
            ])->postJson(self::FORGOT_ENDPOINT, [
                'email' => 'test@example.com',
            ])
        );

        $this->postJson(self::FORGOT_ENDPOINT, [
            'email' => 'other@example.com',
        ])->assertOk();

        Queue::assertPushed(SendPasswordResetLink::class, 4);
    }

    public function test_forgot_password_ip_limit_covers_multiple_accounts(): void
    {
        Queue::fake();

        $this->withServerVariables([
            'REMOTE_ADDR' => '192.0.2.1',
        ]);

        for ($i = 1; $i <= 10; $i++) {
            $this->postJson(self::FORGOT_ENDPOINT, [
                'email' => "user{$i}@example.com",
            ])->assertOk();
        }

        $this->assertRateLimited(
            $this->postJson(self::FORGOT_ENDPOINT, [
                'email' => 'another@example.com',
            ])
        );

        $this->withServerVariables([
            'REMOTE_ADDR' => '192.0.2.2',
        ])->postJson(self::FORGOT_ENDPOINT, [
            'email' => 'another@example.com',
        ])->assertOk();

        Queue::assertPushed(SendPasswordResetLink::class, 11);
    }

    public function test_reset_password_limit_uses_normalized_account_and_ip(): void
    {
        $this->withServerVariables([
            'REMOTE_ADDR' => '192.0.2.1',
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $this->postJson(
                self::RESET_ENDPOINT,
                $this->resetPayload(
                    ' TEST@EXAMPLE.COM ',
                    str_repeat('a', 64)
                )
            )->assertUnprocessable()
                ->assertJsonPath(
                    'error.code',
                    'invalid_reset_token'
                );
        }

        $this->assertRateLimited(
            $this->postJson(
                self::RESET_ENDPOINT,
                $this->resetPayload(
                    'test@example.com',
                    str_repeat('a', 64)
                )
            )
        );

        $this->postJson(
            self::RESET_ENDPOINT,
            $this->resetPayload(
                'other@example.com',
                str_repeat('a', 64)
            )
        )->assertUnprocessable()
            ->assertJsonPath(
                'error.code',
                'invalid_reset_token'
            );

        $this->withServerVariables([
            'REMOTE_ADDR' => '192.0.2.2',
        ])->postJson(
            self::RESET_ENDPOINT,
            $this->resetPayload(
                'test@example.com',
                str_repeat('a', 64)
            )
        )->assertUnprocessable()
            ->assertJsonPath(
                'error.code',
                'invalid_reset_token'
            );
    }

    public function test_expired_tokens_can_be_removed_without_removing_valid_tokens(): void
    {
        $expiredUser = User::factory()->create();
        $validUser = User::factory()->create();

        $broker = Password::broker('users');

        $expiredToken = $broker->createToken($expiredUser);

        $this->travel(29)->minutes();

        $this->assertTrue(
            $broker->tokenExists(
                $expiredUser,
                $expiredToken
            )
        );

        $this->travel(2)->minutes();

        $validToken = $broker->createToken($validUser);

        $this->assertFalse(
            $broker->tokenExists(
                $expiredUser,
                $expiredToken
            )
        );

        $this->artisan('auth:clear-resets', [
            'name' => 'users',
        ])->assertExitCode(0);

        $this->assertDatabaseMissing(
            'password_reset_tokens',
            ['email' => $expiredUser->email]
        );

        $this->assertDatabaseHas(
            'password_reset_tokens',
            ['email' => $validUser->email]
        );

        $this->assertTrue(
            $broker->tokenExists(
                $validUser,
                $validToken
            )
        );
    }

    public function test_failed_reset_rolls_back_password_and_session_changes(): void
    {
        $user = User::factory()->create();

        $originalHash = $user->password;
        $originalRememberToken = $user->remember_token;

        $issued = app(AuthSessionService::class)
            ->create($user);

        $broker = Password::broker('users');

        $token = $broker->createToken($user);

        $this->app->instance(
            CredentialInvalidationService::class,
            new class extends CredentialInvalidationService
            {
                public function invalidateAll(
                    int $userId,
                    string $reason
                ): void {
                    parent::invalidateAll(
                        $userId,
                        $reason
                    );

                    throw new RuntimeException(
                        'Simulated password reset failure.'
                    );
                }
            }
        );

        $this->postJson(
            self::RESET_ENDPOINT,
            $this->resetPayload($user->email, $token)
        )->assertStatus(500)
            ->assertJsonPath(
                'error.code',
                'internal_error'
            );

        $user->refresh();

        $this->assertSame(
            $originalHash,
            $user->password
        );

        $this->assertSame(
            $originalRememberToken,
            $user->remember_token
        );

        $this->assertSame(0, $user->auth_version);

        $this->assertNull(
            $issued['session']->refresh()->revoked_at
        );

        $this->assertTrue(
            $broker->tokenExists($user, $token)
        );

        $this->getJson('/api/auth/me', [
            'Authorization' => 'Bearer '.$issued['access_token'],
        ])->assertOk();
    }

    public function test_password_reset_disallows_log_mailer(): void
    {
        Mail::fake();

        config([
            'mail.default' => 'log',
        ]);

        $user = User::factory()->create();

        try {
            app(ForgotPasswordService::class)
                ->sendLink($user->email);

            $this->fail(
                'An unsafe mail transport was accepted.'
            );
        } catch (LogicException $exception) {
            $this->assertSame(
                'Password reset requires a secure mail transport.',
                $exception->getMessage()
            );
        }

        Mail::assertNothingSent();
    }

    public function test_mail_delivery_failure_does_not_expose_sensitive_exception_details(): void
    {
        $user = User::factory()->create();

        config([
            'mail.default' => 'array',
        ]);

        Mail::shouldReceive('mailer')
            ->once()
            ->with('array')
            ->andThrow(
                new RuntimeException(
                    'Sensitive SMTP exception details.'
                )
            );

        Log::spy();

        try {
            (new SendPasswordResetLink($user->email))
                ->handle(app(ForgotPasswordService::class));

            $this->fail(
                'Mail delivery should have failed.'
            );
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Password reset delivery failed.',
                $exception->getMessage()
            );

            $this->assertNull(
                $exception->getPrevious()
            );
        }

        Log::shouldHaveReceived('warning')
            ->once()
            ->with(
                'Password reset delivery failed.',
                [
                    'exception_type' => RuntimeException::class,
                ]
            );

        $this->assertDatabaseHas(
            'password_reset_tokens',
            ['email' => $user->email]
        );

        $this->assertSame(
            0,
            $user->refresh()->auth_version
        );
    }

    public function test_database_queue_payload_does_not_contain_plaintext_email(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(
                str_repeat('a', 32)
            ),
            'queue.default' => 'database',
            'queue.connections.database.after_commit' => false,
        ]);

        $email = 'private-reset@example.com';

        $this->postJson(self::FORGOT_ENDPOINT, [
            'email' => $email,
        ])->assertOk();

        $this->assertDatabaseCount('jobs', 1);

        $payload = DB::table('jobs')->value('payload');

        $this->assertIsString($payload);

        $this->assertStringNotContainsString(
            $email,
            $payload
        );

        $this->assertDatabaseCount(
            'password_reset_tokens',
            0
        );
    }
}
