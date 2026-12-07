<?php

namespace Tests\Feature;

use App\Jobs\SendPasswordResetLink;
use App\Mail\PasswordResetMail;
use App\Models\User;
use App\Services\Auth\ForgotPasswordService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/auth/forgot-password';

    public function test_existing_and_unknown_accounts_receive_identical_responses(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $existing = $this->postJson(self::ENDPOINT, [
            'email' => $user->email,
        ]);

        $unknown = $this->postJson(self::ENDPOINT, [
            'email' => 'unknown@example.com',
        ]);

        $existing->assertOk()
            ->assertExactJson([
                'data' => ['success' => true],
            ])
            ->assertHeader('Cache-Control', 'no-store, private');

        $unknown->assertOk();

        $this->assertSame(
            $existing->getContent(),
            $unknown->getContent()
        );

        Queue::assertPushed(SendPasswordResetLink::class, 2);

        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_email_is_normalized_before_dispatch(): void
    {
        Queue::fake();

        $this->postJson(self::ENDPOINT, [
            'email' => "\u{00A0}TEST@EXAMPLE.COM ",
        ])->assertOk();

        Queue::assertPushed(
            SendPasswordResetLink::class,
            fn (SendPasswordResetLink $job) => $job->email === 'test@example.com'
        );
    }

    public function test_invalid_email_is_rejected(): void
    {
        Queue::fake();

        $this->postJson(self::ENDPOINT, [
            'email' => 'invalid-email',
        ])->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed');

        Queue::assertNothingPushed();
    }

    public function test_email_from_query_string_is_not_accepted(): void
    {
        Queue::fake();

        $this->postJson(
            self::ENDPOINT.'?email=user@example.com',
            []
        )->assertUnprocessable();

        Queue::assertNothingPushed();
    }

    public function test_password_reset_job_is_encrypted(): void
    {
        $job = new SendPasswordResetLink('test@example.com');

        $this->assertInstanceOf(
            ShouldBeEncrypted::class,
            $job
        );
    }

    public function test_unknown_account_does_not_receive_mail(): void
    {
        Mail::fake();

        app(ForgotPasswordService::class)
            ->sendLink('unknown@example.com');

        Mail::assertNothingSent();

        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_existing_account_receives_a_hashed_reset_token(): void
    {
        Mail::fake();

        $user = User::factory()->create();

        app(ForgotPasswordService::class)
            ->sendLink($user->email);

        $record = DB::table('password_reset_tokens')
            ->where('email', $user->email)
            ->first();

        $this->assertNotNull($record);

        $this->assertSame(
            'argon2id',
            password_get_info($record->token)['algoName']
        );

        Mail::assertSent(
            PasswordResetMail::class,
            function (PasswordResetMail $mail) use ($user, $record) {
                $parts = parse_url($mail->resetUrl);

                parse_str($parts['fragment'], $parameters);

                $this->assertSame(
                    $user->email,
                    $parameters['email']
                );

                $this->assertMatchesRegularExpression(
                    '/\A[a-f0-9]{64}\z/',
                    $parameters['token']
                );

                $this->assertNotSame(
                    $parameters['token'],
                    $record->token
                );

                $this->assertTrue(
                    Hash::check(
                        $parameters['token'],
                        $record->token
                    )
                );

                $this->assertTrue(
                    Password::broker('users')->tokenExists(
                        $user,
                        $parameters['token']
                    )
                );

                return $mail->hasTo($user->email);
            }
        );
    }

    public function test_reset_link_uses_trusted_frontend_origin(): void
    {
        Mail::fake();

        config([
            'cors.allowed_origins' => [
                'https://frontend.example.com',
            ],
        ]);

        $user = User::factory()->create();

        app(ForgotPasswordService::class)
            ->sendLink($user->email);

        Mail::assertSent(
            PasswordResetMail::class,
            fn (PasswordResetMail $mail) => str_starts_with(
                $mail->resetUrl,
                'https://frontend.example.com/reset-password#'
            )
        );
    }

    public function test_recent_token_is_not_replaced(): void
    {
        Mail::fake();

        $user = User::factory()->create();

        $service = app(ForgotPasswordService::class);

        $service->sendLink($user->email);

        $first = DB::table('password_reset_tokens')
            ->where('email', $user->email)
            ->value('token');

        $service->sendLink($user->email);

        $second = DB::table('password_reset_tokens')
            ->where('email', $user->email)
            ->value('token');

        $this->assertSame($first, $second);

        Mail::assertSent(PasswordResetMail::class, 1);
    }

    public function test_new_token_replaces_previous_token_after_throttle(): void
    {
        Mail::fake();

        $user = User::factory()->create();

        $service = app(ForgotPasswordService::class);

        $service->sendLink($user->email);

        $first = DB::table('password_reset_tokens')
            ->where('email', $user->email)
            ->value('token');

        $this->travel(61)->seconds();

        $service->sendLink($user->email);

        $second = DB::table('password_reset_tokens')
            ->where('email', $user->email)
            ->value('token');

        $this->assertNotSame($first, $second);

        $this->assertDatabaseCount('password_reset_tokens', 1);

        Mail::assertSent(PasswordResetMail::class, 2);
    }
}
