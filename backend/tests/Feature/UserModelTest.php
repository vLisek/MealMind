<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsDatabaseRejections;
use Tests\TestCase;

class UserModelTest extends TestCase
{
    use AssertsDatabaseRejections;
    use RefreshDatabase;

    public function test_new_user_has_default_role_and_auth_version(): void
    {
        $user = User::factory()->create()->refresh();

        $this->assertSame(UserRole::User, $user->role);
        $this->assertSame(0, $user->auth_version);
        $this->assertFalse($user->isAdmin());
    }

    public function test_admin_factory_state_creates_administrator(): void
    {
        $admin = User::factory()->admin()->create()->refresh();

        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertTrue($admin->isAdmin());
    }

    public function test_database_rejects_invalid_role(): void
    {
        $this->assertDatabaseRejects(
            fn () => DB::table('users')->insert($this->rawUserRow(['role' => 'superuser'])),
            self::SQLSTATE_CHECK_VIOLATION,
            'Invalid role was accepted by the database.'
        );
    }

    public function test_database_rejects_negative_auth_version(): void
    {
        $this->assertDatabaseRejects(
            fn () => DB::table('users')->insert($this->rawUserRow(['auth_version' => -1])),
            self::SQLSTATE_CHECK_VIOLATION,
            'Negative auth_version was accepted by the database.'
        );
    }

    public function test_database_accepts_zero_and_positive_auth_version(): void
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['auth_version' => 7]);

        $this->assertSame(7, $user->refresh()->auth_version);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function trimmedEmails(): array
    {
        return [
            'spaces and uppercase' => ['  Mixed.Case@Example.COM  ', 'mixed.case@example.com'],
            'tab and newline' => ["\t\nuser@example.com\r\n", 'user@example.com'],
            'no-break space' => ["\u{00A0}user@example.com\u{00A0}", 'user@example.com'],
            'ideographic space' => ["\u{3000}user@example.com\u{3000}", 'user@example.com'],
            'zero-width space' => ["\u{200B}user@example.com", 'user@example.com'],
            'already normalized' => ['user@example.com', 'user@example.com'],
        ];
    }

    #[DataProvider('trimmedEmails')]
    public function test_email_is_normalized_and_accepted_by_database(string $input, string $expected): void
    {
        $user = User::create([
            'name' => 'Case Test',
            'email' => $input,
            'password' => 'a-long-enough-password',
        ]);

        $this->assertSame($expected, $user->email);
        $this->assertDatabaseHas('users', ['email' => $expected]);
    }

    public function test_normalized_email_uniqueness_is_enforced_by_database(): void
    {
        User::factory()->create(['email' => 'dupe@example.com']);

        $this->assertDatabaseRejects(
            fn () => User::factory()->create(['email' => "\t DUPE@Example.com\u{00A0}"]),
            self::SQLSTATE_UNIQUE_VIOLATION,
            'Duplicate normalized email was accepted.'
        );
    }

    /**
     * Adresy, które model normalizuje do postaci niedozwolonej w bazie
     * (obsługiwany format to ASCII bez białych znaków) albo które trafiają
     * do bazy z pominięciem modelu.
     *
     * @return array<string, array{0: string}>
     */
    public static function emailsRejectedByDatabase(): array
    {
        return [
            'uppercase' => ['Upper@Example.com'],
            'leading space' => [' padded@example.com'],
            'trailing space' => ['padded@example.com '],
            'trailing tab' => ["padded@example.com\t"],
            'internal space' => ['two words@example.com'],
            'no-break space' => ["user@example.com\u{00A0}"],
            'non-ascii letter' => ['jörg@example.com'],
            'non-ascii domain' => ['user@bücher.example'],
            'turkish dotted capital I' => ["\u{0130}user@example.com"],
            'empty string' => [''],
        ];
    }

    #[DataProvider('emailsRejectedByDatabase')]
    public function test_database_rejects_unsupported_email_format_inserted_directly(string $email): void
    {
        $this->assertDatabaseRejects(
            fn () => DB::table('users')->insert($this->rawUserRow(['email' => $email])),
            self::SQLSTATE_CHECK_VIOLATION,
            'Unsupported email format was accepted by the database.'
        );
    }

    public function test_model_normalized_non_ascii_email_is_still_rejected_by_database(): void
    {
        $this->assertDatabaseRejects(
            fn () => User::factory()->create(['email' => '  JÖRG@Example.com ']),
            self::SQLSTATE_CHECK_VIOLATION,
            'Non-ASCII email was accepted.'
        );
    }

    public function test_email_check_constraint_uses_explicit_c_collation(): void
    {
        $definition = DB::selectOne(
            "SELECT pg_get_constraintdef(oid) AS def FROM pg_constraint WHERE conname = 'users_email_normalized_check'"
        )->def;

        $this->assertSame(2, substr_count($definition, 'COLLATE "C"'));
    }

    public function test_security_fields_are_protected_from_mass_assignment(): void
    {
        $user = User::create([
            'name' => 'Mass Assign',
            'email' => 'mass@example.com',
            'password' => 'a-long-enough-password',
            'role' => 'admin',
            'auth_version' => 99,
        ])->refresh();

        $this->assertSame(UserRole::User, $user->role);
        $this->assertSame(0, $user->auth_version);

        $user->update(['role' => 'admin', 'auth_version' => 5]);

        $this->assertSame(UserRole::User, $user->refresh()->role);
        $this->assertSame(0, $user->auth_version);
    }

    public function test_password_is_hashed(): void
    {
        $user = User::create([
            'name' => 'Hash Test',
            'email' => 'hash@example.com',
            'password' => 'a-long-enough-password',
        ]);

        $this->assertNotSame('a-long-enough-password', $user->password);
        $this->assertTrue(Hash::check('a-long-enough-password', $user->password));
    }

    public function test_serialization_hides_sensitive_attributes(): void
    {
        $user = User::factory()->create();

        $array = $user->refresh()->toArray();
        $json = $user->toJson();

        $this->assertArrayNotHasKey('password', $array);
        $this->assertArrayNotHasKey('remember_token', $array);
        $this->assertArrayNotHasKey('auth_version', $array);
        $this->assertStringNotContainsString('remember_token', $json);
        $this->assertStringNotContainsString('auth_version', $json);
        $this->assertSame('user', $array['role']);
    }

    public function test_database_has_no_custom_functions_or_triggers(): void
    {
        $triggers = DB::selectOne('SELECT count(*) AS c FROM pg_trigger WHERE NOT tgisinternal');
        $functions = DB::selectOne(
            "SELECT count(*) AS c FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace WHERE n.nspname = 'public'"
        );

        $this->assertSame(0, (int) $triggers->c);
        $this->assertSame(0, (int) $functions->c);
    }
}
