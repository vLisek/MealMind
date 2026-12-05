<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Concerns\AssertsDatabaseRejections;
use Tests\TestCase;

/**
 * Sprawdza migracje na bazie z danymi w kształcie M01.
 *
 * Nowe migracje są cofane bezpośrednio (down()), następnie wstawiane są
 * dane „sprzed” #22 i migracje uruchamiane ponownie (up()). Całość odbywa się
 * w transakcji RefreshDatabase (DDL w PostgreSQL jest transakcyjny).
 */
class UserMigrationTest extends TestCase
{
    use AssertsDatabaseRejections;
    use RefreshDatabase;

    private function migration(string $file): Migration
    {
        return require database_path("migrations/{$file}.php");
    }

    private function usersMigration(): object
    {
        return $this->migration('2026_12_05_100000_add_security_fields_to_users_table');
    }

    private function profilesMigration(): Migration
    {
        return $this->migration('2026_12_05_100100_create_user_profiles_table');
    }

    private function rollBackNewMigrations(): void
    {
        $this->profilesMigration()->down();
        $this->usersMigration()->down();
    }

    public function test_migrations_on_empty_database_create_expected_schema(): void
    {
        $this->assertTrue(Schema::hasColumns('users', ['role', 'auth_version']));
        $this->assertTrue(Schema::hasTable('user_profiles'));
        $this->assertSame(0, DB::table('user_profiles')->count());
    }

    public function test_upgrade_preserves_m01_data_normalizes_emails_and_backfills_profiles(): void
    {
        $this->rollBackNewMigrations();
        $this->assertFalse(Schema::hasColumn('users', 'role'));
        $this->assertFalse(Schema::hasTable('user_profiles'));

        $createdAt = '2026-12-01 10:00:00';
        DB::table('users')->insert([
            [
                'name' => 'Alice',
                'email' => 'Alice@Example.COM',
                'password' => 'hash-alice',
                'remember_token' => 'token-a',
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ],
            [
                'name' => 'Bob',
                'email' => ' bob@example.com ',
                'password' => 'hash-bob',
                'remember_token' => null,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ],
            [
                'name' => 'Carol',
                'email' => 'carol@example.com',
                'password' => 'hash-carol',
                'remember_token' => null,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ],
        ]);
        $idsBefore = DB::table('users')->orderBy('id')->pluck('id')->all();

        $this->usersMigration()->up();
        $this->profilesMigration()->up();

        $users = DB::table('users')->orderBy('id')->get();

        $this->assertSame($idsBefore, $users->pluck('id')->all());
        $this->assertSame(['Alice', 'Bob', 'Carol'], $users->pluck('name')->all());
        $this->assertSame(
            ['alice@example.com', 'bob@example.com', 'carol@example.com'],
            $users->pluck('email')->all()
        );
        $this->assertSame(['hash-alice', 'hash-bob', 'hash-carol'], $users->pluck('password')->all());
        $this->assertSame('token-a', $users[0]->remember_token);
        $this->assertSame([$createdAt, $createdAt, $createdAt], $users->pluck('created_at')->all());
        $this->assertSame(['user', 'user', 'user'], $users->pluck('role')->all());
        $this->assertSame([0, 0, 0], $users->pluck('auth_version')->map(fn ($v) => (int) $v)->all());

        $profiles = DB::table('user_profiles')->orderBy('user_id')->get();
        $this->assertSame($idsBefore, $profiles->pluck('user_id')->all());
        $this->assertSame('[]', $profiles[0]->allergies);
        $this->assertNull($profiles[0]->diet_type);
        $this->assertNotNull($profiles[0]->created_at);
    }

    public function test_upgrade_aborts_without_changes_when_normalized_emails_collide(): void
    {
        $this->rollBackNewMigrations();

        DB::table('users')->insert([
            ['name' => 'First', 'email' => 'Dup@Example.com', 'password' => 'h1', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Second', 'email' => 'dup@example.com', 'password' => 'h2', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Other', 'email' => 'Other@Example.com', 'password' => 'h3', 'created_at' => now(), 'updated_at' => now()],
        ]);

        try {
            $this->usersMigration()->up();
            $this->fail('Migration should abort on email collisions.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('colliding accounts', $e->getMessage());
        }

        $this->assertSame(3, DB::table('users')->count());
        $emails = DB::table('users')->pluck('email')->all();
        sort($emails, SORT_STRING);
        $this->assertSame(['Dup@Example.com', 'Other@Example.com', 'dup@example.com'], $emails);
        $this->assertFalse(Schema::hasColumn('users', 'role'));
    }

    public function test_upgrade_normalizes_unicode_whitespace_around_existing_emails(): void
    {
        $this->rollBackNewMigrations();

        DB::table('users')->insert([
            ['name' => 'Nbsp', 'email' => "\u{00A0}Nbsp@Example.com\t", 'password' => 'h', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Ideo', 'email' => "\u{3000}ideo@example.com\n", 'password' => 'h', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->usersMigration()->up();

        $emails = DB::table('users')->orderBy('name')->pluck('email')->all();
        $this->assertSame(['ideo@example.com', 'nbsp@example.com'], $emails);
    }

    public function test_upgrade_aborts_when_collision_is_hidden_behind_whitespace(): void
    {
        $this->rollBackNewMigrations();

        DB::table('users')->insert([
            ['name' => 'A', 'email' => 'same@example.com', 'password' => 'h', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'B', 'email' => "\u{00A0}SAME@example.com", 'password' => 'h', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('colliding accounts');

        $this->usersMigration()->up();
    }

    public function test_upgrade_aborts_without_changes_for_unsupported_email_format(): void
    {
        $this->rollBackNewMigrations();

        DB::table('users')->insert([
            ['name' => 'Ok', 'email' => 'Fine@Example.com', 'password' => 'h', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Unicode', 'email' => 'Jörg@example.com', 'password' => 'h', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Spaced', 'email' => 'two words@example.com', 'password' => 'h', 'created_at' => now(), 'updated_at' => now()],
        ]);

        try {
            $this->usersMigration()->up();
            $this->fail('Migration should abort for unsupported email formats.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('unsupported email format', $e->getMessage());
            $this->assertStringNotContainsString('example.com', $e->getMessage());
        }

        $this->assertSame('Fine@Example.com', DB::table('users')->where('name', 'Ok')->value('email'));
        $this->assertFalse(Schema::hasColumn('users', 'role'));
    }

    public function test_migration_and_model_normalize_emails_identically(): void
    {
        $migration = $this->usersMigration();

        foreach ([
            '  Mixed@Example.COM ',
            "\t\nTab@example.com\r",
            "\u{00A0}nb@example.com\u{00A0}",
            "\u{3000}wide@example.com",
            "\u{200B}zw@example.com",
            "\u{FEFF}bom@example.com",
            'İstanbul@example.com',
            'ÜMLAUT@Example.com',
            'plain@example.com',
        ] as $input) {
            $this->assertSame(
                User::normalizeEmail($input),
                $migration->normalizeEmail($input),
                'Normalization differs for: '.bin2hex($input)
            );
        }
    }

    public function test_down_and_up_round_trip_restores_schema(): void
    {
        $this->rollBackNewMigrations();

        $this->assertFalse(Schema::hasColumn('users', 'auth_version'));
        $this->assertFalse(Schema::hasTable('user_profiles'));

        $this->usersMigration()->up();
        $this->profilesMigration()->up();

        $this->assertTrue(Schema::hasColumns('users', ['role', 'auth_version']));
        $this->assertTrue(Schema::hasTable('user_profiles'));
    }
}
