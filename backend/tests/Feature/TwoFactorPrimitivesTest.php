<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\RecoveryCodeService;
use App\Services\Auth\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

class TwoFactorPrimitivesTest extends TestCase
{
    use InteractsWithTwoFactor;
    use RefreshDatabase;

    /** RFC 6238 appendix B seed "12345678901234567890" in Base32. */
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    private function totp(): TotpService
    {
        return app(TotpService::class);
    }

    private function recovery(): RecoveryCodeService
    {
        return app(RecoveryCodeService::class);
    }

    public function test_codes_match_rfc_6238_sha1_test_vectors(): void
    {
        // T = 59, 1111111109, 1234567890, 2000000000 (6 low digits of the
        // 8-digit RFC values).
        $this->assertSame('287082', $this->totp()->codeForStep(self::RFC_SECRET, intdiv(59, 30)));
        $this->assertSame('081804', $this->totp()->codeForStep(self::RFC_SECRET, intdiv(1111111109, 30)));
        $this->assertSame('005924', $this->totp()->codeForStep(self::RFC_SECRET, intdiv(1234567890, 30)));
        $this->assertSame('279037', $this->totp()->codeForStep(self::RFC_SECRET, intdiv(2000000000, 30)));
    }

    public function test_secret_has_160_bits_and_is_unique(): void
    {
        $secrets = [];

        for ($i = 0; $i < 20; $i++) {
            $secret = $this->totp()->generateSecret();

            $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/D', $secret);
            $secrets[] = $secret;
        }

        $this->assertCount(20, array_unique($secrets));
    }

    public function test_provisioning_uri_is_compatible_with_authenticator_apps(): void
    {
        $uri = $this->totp()->provisioningUri(self::RFC_SECRET, 'user+x@example.com');

        $this->assertSame(
            'otpauth://totp/MealMind%3Auser%2Bx%40example.com?issuer=MealMind&secret='.self::RFC_SECRET,
            $uri
        );
    }

    public static function colonEmails(): array
    {
        return [
            'quoted local part' => ['"a:b"@example.com', 'MealMind%3A%22a_b%22%40example.com'],
            'IPv6 literal' => ['a@[IPv6:2001:db8::1]', 'MealMind%3Aa%40%5BIPv6_2001_db8__1%5D'],
            'encoded colon' => ['a%3Ab%3ac@example.com', 'MealMind%3Aa_b_c%40example.com'],
        ];
    }

    #[DataProvider('colonEmails')]
    public function test_provisioning_uri_replaces_colons_in_the_account_name(
        string $email,
        string $label
    ): void {
        $uri = $this->totp()->provisioningUri(self::RFC_SECRET, $email);

        $this->assertSame(
            'otpauth://totp/'.$label.'?issuer=MealMind&secret='.self::RFC_SECRET,
            $uri
        );
    }

    public function test_previous_current_and_next_steps_are_accepted(): void
    {
        $this->freezeTotpTime();
        $now = $this->totp()->currentStep();

        foreach ([-1, 0, 1] as $offset) {
            $code = $this->totpCode(self::RFC_SECRET, $offset);

            $this->assertSame($now + $offset, $this->totp()->matchStep(self::RFC_SECRET, $code, null));
        }
    }

    public function test_steps_outside_the_window_are_rejected(): void
    {
        $this->freezeTotpTime();

        foreach ([-3, -2, 2, 3] as $offset) {
            $code = $this->totpCode(self::RFC_SECRET, $offset);

            // Guard against an accidental collision with an accepted step.
            $accepted = array_map(fn ($o) => $this->totpCode(self::RFC_SECRET, $o), [-1, 0, 1]);

            if (in_array($code, $accepted, true)) {
                continue;
            }

            $this->assertNull($this->totp()->matchStep(self::RFC_SECRET, $code, null), "offset {$offset}");
        }
    }

    public function test_steps_at_or_before_the_last_used_step_are_rejected(): void
    {
        $this->freezeTotpTime();
        $now = $this->totp()->currentStep();

        // A code accepted for N+1 blocks N+1 and every earlier step.
        foreach ([-1, 0, 1] as $offset) {
            $this->assertNull($this->totp()->matchStep(
                self::RFC_SECRET,
                $this->totpCode(self::RFC_SECRET, $offset),
                $now + 1
            ));
        }

        // A code accepted for N-1 still allows N and N+1.
        $this->assertNull($this->totp()->matchStep(self::RFC_SECRET, $this->totpCode(self::RFC_SECRET, -1), $now - 1));
        $this->assertSame($now, $this->totp()->matchStep(self::RFC_SECRET, $this->totpCode(self::RFC_SECRET, 0), $now - 1));
        $this->assertSame($now + 1, $this->totp()->matchStep(self::RFC_SECRET, $this->totpCode(self::RFC_SECRET, 1), $now - 1));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function malformedTotpCodes(): array
    {
        return [
            'empty' => [''],
            'five digits' => ['12345'],
            'seven digits' => ['1234567'],
            'letters' => ['12a456'],
            'leading space' => [' 123456'],
            'trailing newline' => ["123456\n"],
            'fullwidth digits' => ['１２３４５６'],
            'arabic-indic digits' => ['١٢٣٤٥٦'],
            'signed' => ['+12345'],
        ];
    }

    #[DataProvider('malformedTotpCodes')]
    public function test_malformed_totp_codes_are_rejected(string $code): void
    {
        $this->freezeTotpTime();

        $this->assertNull($this->totp()->matchStep(self::RFC_SECRET, $code, null));
    }

    public function test_invalid_configuration_is_rejected(): void
    {
        config(['security.two_factor.window_steps' => 2]);

        $this->expectException(LogicException::class);

        app(TotpService::class);
    }

    public function test_recovery_codes_have_the_agreed_format_and_are_stored_hashed(): void
    {
        $user = User::factory()->create();

        $codes = DB::transaction(fn () => $this->recovery()->replace($user));

        $this->assertCount(10, $codes);
        $this->assertCount(10, array_unique($codes));

        $stored = DB::table('two_factor_recovery_codes')->where('user_id', $user->id)->pluck('code_hash')->all();
        $this->assertCount(10, $stored);

        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[A-Z2-7]{5}-[A-Z2-7]{5}-[A-Z2-7]{5}-[A-Z2-7]{5}-[A-Z2-7]{6}$/D', $code);

            $normalized = str_replace('-', '', $code);
            $this->assertSame(26, strlen($normalized));
            $this->assertContains(hash('sha256', $normalized), $stored);
            $this->assertNotContains($normalized, $stored);
        }
    }

    public function test_recovery_code_input_is_normalized(): void
    {
        $code = 'ABCDE-FGHIJ-KLMNO-PQRST-UVWXYZ';
        $expected = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

        $this->assertSame($expected, $this->recovery()->normalize($code));
        $this->assertSame($expected, $this->recovery()->normalize(strtolower($code)));
        $this->assertSame($expected, $this->recovery()->normalize('abcde fghij klmno pqrst uvwxyz'));
        $this->assertSame($expected, $this->recovery()->normalize($expected));
        $this->assertSame($expected, $this->recovery()->normalize('-'.$code.'-'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function malformedRecoveryCodes(): array
    {
        return [
            'empty' => [''],
            '25 characters' => [str_repeat('A', 25)],
            '27 characters' => [str_repeat('A', 27)],
            'digit 0' => [str_repeat('A', 25).'0'],
            'digit 1' => [str_repeat('A', 25).'1'],
            'digit 8' => [str_repeat('A', 25).'8'],
            'padding' => [str_repeat('A', 25).'='],
            'tab' => [str_repeat('A', 13)."\t".str_repeat('A', 13)],
            'nbsp' => [str_repeat('A', 13)."\u{00A0}".str_repeat('A', 13)],
            'ideographic space' => [str_repeat('A', 13)."\u{3000}".str_repeat('A', 13)],
            'zero width space' => [str_repeat('A', 13)."\u{200B}".str_repeat('A', 13)],
            'non ascii letter' => [str_repeat('A', 25).'Ą'],
            'fullwidth letter' => [str_repeat('A', 25).'Ａ'],
            'underscore' => [str_repeat('A', 13).'_'.str_repeat('A', 13)],
        ];
    }

    #[DataProvider('malformedRecoveryCodes')]
    public function test_malformed_recovery_codes_are_rejected(string $code): void
    {
        $this->assertNull($this->recovery()->normalize($code));
    }

    public function test_recovery_code_can_be_used_once_and_only_by_its_owner(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $codes = DB::transaction(fn () => $this->recovery()->replace($user));

        $this->assertFalse(DB::transaction(fn () => $this->recovery()->consume($other, $codes[0])));
        $this->assertTrue(DB::transaction(fn () => $this->recovery()->consume($user, strtolower($codes[0]))));
        $this->assertFalse(DB::transaction(fn () => $this->recovery()->consume($user, $codes[0])));
        $this->assertTrue(DB::transaction(fn () => $this->recovery()->consume($user, $codes[1])));

        $this->assertSame(2, DB::table('two_factor_recovery_codes')->where('user_id', $user->id)->whereNotNull('used_at')->count());
    }

    public function test_rolled_back_consumption_restores_the_code(): void
    {
        $user = User::factory()->create();
        $codes = DB::transaction(fn () => $this->recovery()->replace($user));

        try {
            DB::transaction(function () use ($user, $codes) {
                $this->assertTrue($this->recovery()->consume($user, $codes[0]));

                throw new \RuntimeException('operation failed');
            });
        } catch (\RuntimeException) {
        }

        $this->assertTrue(DB::transaction(fn () => $this->recovery()->consume($user, $codes[0])));
    }

    public function test_replacing_codes_invalidates_the_previous_set(): void
    {
        $user = User::factory()->create();

        $old = DB::transaction(fn () => $this->recovery()->replace($user));
        $new = DB::transaction(fn () => $this->recovery()->replace($user));

        $this->assertSame([], array_intersect($old, $new));
        $this->assertSame(10, DB::table('two_factor_recovery_codes')->where('user_id', $user->id)->count());

        foreach ($old as $code) {
            $this->assertFalse(DB::transaction(fn () => $this->recovery()->consume($user, $code)));
        }
    }
}
