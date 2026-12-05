<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
            'Invalid role was accepted by the database.'
        );
    }

    public function test_database_rejects_negative_auth_version(): void
    {
        $this->assertDatabaseRejects(
            fn () => DB::table('users')->insert($this->rawUserRow(['auth_version' => -1])),
            'Negative auth_version was accepted by the database.'
        );
    }

    public function test_database_accepts_zero_and_positive_auth_version(): void
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['auth_version' => 7]);

        $this->assertSame(7, $user->refresh()->auth_version);
    }

    public function test_email_is_normalized_on_assignment(): void
    {
        $user = User::create([
            'name' => 'Case Test',
            'email' => "  Mixed.Case@Example.COM \t",
            'password' => 'a-long-enough-password',
        ]);

        $this->assertSame('mixed.case@example.com', $user->email);
        $this->assertDatabaseHas('users', ['email' => 'mixed.case@example.com']);
    }

    public function test_normalized_email_uniqueness_is_enforced_by_database(): void
    {
        User::factory()->create(['email' => 'dupe@example.com']);

        $this->assertDatabaseRejects(
            fn () => User::factory()->create(['email' => '  DUPE@Example.com ']),
            'Duplicate normalized email was accepted.'
        );
    }

    public function test_database_rejects_non_normalized_email_inserted_directly(): void
    {
        $this->assertDatabaseRejects(
            fn () => DB::table('users')->insert($this->rawUserRow(['email' => 'Upper@Example.com'])),
            'Non-normalized email was accepted by the database.'
        );

        $this->assertDatabaseRejects(
            fn () => DB::table('users')->insert($this->rawUserRow(['email' => ' padded@example.com'])),
            'Email with surrounding spaces was accepted by the database.'
        );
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
        $this->assertStringNotContainsString('remember_token', $json);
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
