<?php

namespace Tests\Feature;

use App\Models\AuthChallenge;
use App\Models\TwoFactorRecoveryCode;
use App\Models\User;
use App\Models\UserTwoFactor;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsDatabaseRejections;
use Tests\TestCase;

class TwoFactorMigrationTest extends TestCase
{
    use AssertsDatabaseRejections;
    use RefreshDatabase;

    private const MIGRATIONS = [
        'database/migrations/2026_12_07_100200_create_auth_challenges_table.php',
        'database/migrations/2026_12_07_100100_create_two_factor_recovery_codes_table.php',
        'database/migrations/2026_12_07_100000_create_user_two_factors_table.php',
    ];

    /**
     * @return array<string, array{string, array<string, array{string, string, ?string}>}>
     */
    public static function tableSpecifications(): array
    {
        $tz = 'timestamp with time zone';

        return [
            'user_two_factors' => ['user_two_factors', [
                'user_id' => ['bigint', 'NO', null],
                'secret' => ['text', 'NO', null],
                'setup_expires_at' => [$tz, 'YES', null],
                'confirmed_at' => [$tz, 'YES', null],
                'last_used_step' => ['bigint', 'YES', null],
                'created_at' => [$tz, 'NO', null],
                'updated_at' => [$tz, 'NO', null],
            ]],
            'two_factor_recovery_codes' => ['two_factor_recovery_codes', [
                'id' => ['bigint', 'NO', 'nextval'],
                'user_id' => ['bigint', 'NO', null],
                'code_hash' => ['character', 'NO', null],
                'created_at' => [$tz, 'NO', null],
                'used_at' => [$tz, 'YES', null],
            ]],
            'auth_challenges' => ['auth_challenges', [
                'id' => ['uuid', 'NO', null],
                'user_id' => ['bigint', 'NO', null],
                'token_hash' => ['character', 'NO', null],
                'auth_version' => ['bigint', 'NO', null],
                'purpose' => ['character varying', 'NO', null],
                'attempts' => ['smallint', 'NO', "'0'::smallint"],
                'created_at' => [$tz, 'NO', null],
                'expires_at' => [$tz, 'NO', null],
                'consumed_at' => [$tz, 'YES', null],
            ]],
        ];
    }

    /**
     * @param  array<string, array{string, string, ?string}>  $expected
     */
    #[DataProvider('tableSpecifications')]
    public function test_columns_match_the_specification(string $table, array $expected): void
    {
        $columns = collect(DB::select(
            'SELECT column_name, data_type, is_nullable, column_default,
                    character_maximum_length
             FROM information_schema.columns
             WHERE table_schema = current_schema() AND table_name = ?',
            [$table]
        ))->keyBy('column_name');

        $this->assertEqualsCanonicalizing(
            array_keys($expected),
            $columns->keys()->all(),
            "Unexpected column set in {$table}."
        );

        foreach ($expected as $name => [$type, $nullable, $default]) {
            $column = $columns[$name];

            $this->assertSame($type, $column->data_type, "{$table}.{$name} type");
            $this->assertSame($nullable, $column->is_nullable, "{$table}.{$name} nullability");

            if ($default === null) {
                $this->assertNull($column->column_default, "{$table}.{$name} default");
            } else {
                $this->assertStringStartsWith($default, (string) $column->column_default, "{$table}.{$name} default");
            }
        }

        if ($table !== 'user_two_factors') {
            $hashColumn = $table === 'auth_challenges' ? 'token_hash' : 'code_hash';
            $this->assertSame(64, $columns[$hashColumn]->character_maximum_length);
        }

        if ($table === 'auth_challenges') {
            $this->assertSame(32, $columns['purpose']->character_maximum_length);
        }
    }

    /**
     * @param  array<string, array{string, string, ?string}>  $columns
     */
    #[DataProvider('tableSpecifications')]
    public function test_foreign_key_references_users_with_cascade(string $table, array $columns): void
    {
        $this->assertArrayHasKey('user_id', $columns);

        $fk = DB::selectOne(
            "SELECT confrelid::regclass::text AS target, confdeltype
             FROM pg_constraint
             WHERE conrelid = ?::regclass AND contype = 'f'",
            [$table]
        );

        $this->assertNotNull($fk);
        $this->assertSame('users', $fk->target);
        $this->assertSame('c', $fk->confdeltype);
        $this->assertTrue(Schema::hasIndex($table, ['user_id']));
    }

    public function test_primary_and_unique_keys(): void
    {
        $this->assertTrue(Schema::hasIndex('user_two_factors', ['user_id'], 'primary'));
        $this->assertTrue(Schema::hasIndex('two_factor_recovery_codes', ['user_id', 'code_hash'], 'unique'));
        $this->assertTrue(Schema::hasIndex('auth_challenges', ['token_hash'], 'unique'));
    }

    public function test_max_attempts_constant_matches_the_database_constraint(): void
    {
        $user = User::factory()->create();

        $this->insertChallenge($user, ['attempts' => AuthChallenge::MAX_ATTEMPTS]);

        $this->assertDatabaseRejects(
            fn () => $this->insertChallenge($user, ['attempts' => AuthChallenge::MAX_ATTEMPTS + 1]),
            self::SQLSTATE_CHECK_VIOLATION
        );
    }

    /**
     * @return array<string, array{string, array<string, mixed>, string}>
     */
    public static function rejectedRows(): array
    {
        return [
            'two factor: both pending and confirmed' => ['two_factor', ['confirmed_at' => '2026-12-07 10:00:00+00'], '23514'],
            'two factor: neither pending nor confirmed' => ['two_factor', ['setup_expires_at' => null], '23514'],
            'two factor: negative step' => ['two_factor', ['last_used_step' => -1], '23514'],
            'two factor: empty secret' => ['two_factor', ['secret' => ''], '23514'],
            'two factor: null secret' => ['two_factor', ['secret' => null], '23502'],
            'two factor: null created_at' => ['two_factor', ['created_at' => null], '23502'],
            'two factor: null updated_at' => ['two_factor', ['updated_at' => null], '23502'],
            'two factor: missing user' => ['two_factor', ['user_id' => 999999], '23503'],
            'recovery: uppercase hash' => ['recovery', ['code_hash' => str_repeat('A', 64)], '23514'],
            'recovery: short hash' => ['recovery', ['code_hash' => str_repeat('a', 63)], '23514'],
            'recovery: non ascii hash' => ['recovery', ['code_hash' => str_repeat('a', 63).'ą'], '23514'],
            'recovery: used before created' => ['recovery', ['used_at' => '2026-12-07 09:00:00+00'], '23514'],
            'recovery: null hash' => ['recovery', ['code_hash' => null], '23502'],
            'recovery: null created_at' => ['recovery', ['created_at' => null], '23502'],
            'recovery: missing user' => ['recovery', ['user_id' => 999999], '23503'],
            'challenge: bad purpose' => ['challenge', ['purpose' => 'password_reset'], '23514'],
            'challenge: purpose with trailing space' => ['challenge', ['purpose' => 'two_factor_login '], '23514'],
            'challenge: negative attempts' => ['challenge', ['attempts' => -1], '23514'],
            'challenge: negative auth_version' => ['challenge', ['auth_version' => -1], '23514'],
            'challenge: expires at creation' => ['challenge', ['expires_at' => '2026-12-07 10:00:00+00'], '23514'],
            'challenge: expires before creation' => ['challenge', ['expires_at' => '2026-12-07 09:59:59+00'], '23514'],
            'challenge: consumed before creation' => ['challenge', ['consumed_at' => '2026-12-07 09:00:00+00'], '23514'],
            'challenge: uppercase hash' => ['challenge', ['token_hash' => str_repeat('F', 64)], '23514'],
            'challenge: null expires_at' => ['challenge', ['expires_at' => null], '23502'],
            'challenge: null auth_version' => ['challenge', ['auth_version' => null], '23502'],
            'challenge: null purpose' => ['challenge', ['purpose' => null], '23502'],
            'challenge: missing user' => ['challenge', ['user_id' => 999999], '23503'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('rejectedRows')]
    public function test_database_rejects_invalid_rows(string $kind, array $overrides, string $sqlState): void
    {
        $user = User::factory()->create();

        $this->assertDatabaseRejects(
            fn () => match ($kind) {
                'two_factor' => $this->insertTwoFactor($user, $overrides),
                'recovery' => $this->insertRecoveryCode($user, $overrides),
                'challenge' => $this->insertChallenge($user, $overrides),
            },
            $sqlState
        );
    }

    public function test_unique_constraints(): void
    {
        $user = User::factory()->create();
        $hash = hash('sha256', 'code');

        $this->insertRecoveryCode($user, ['code_hash' => $hash]);
        $this->insertRecoveryCode(User::factory()->create(), ['code_hash' => $hash]);

        $this->assertDatabaseRejects(
            fn () => $this->insertRecoveryCode($user, ['code_hash' => $hash]),
            self::SQLSTATE_UNIQUE_VIOLATION
        );

        $this->insertTwoFactor($user);
        $this->assertDatabaseRejects(
            fn () => $this->insertTwoFactor($user),
            self::SQLSTATE_UNIQUE_VIOLATION
        );

        $token = hash('sha256', 'token');
        $this->insertChallenge($user, ['token_hash' => $token]);
        $this->assertDatabaseRejects(
            fn () => $this->insertChallenge(User::factory()->create(), ['token_hash' => $token]),
            self::SQLSTATE_UNIQUE_VIOLATION
        );
    }

    public function test_confirmed_row_without_expiry_is_accepted(): void
    {
        $user = User::factory()->create();

        $this->insertTwoFactor($user, [
            'setup_expires_at' => null,
            'confirmed_at' => '2026-12-07 10:00:00+00',
            'last_used_step' => 0,
        ]);

        $this->assertTrue(UserTwoFactor::findOrFail($user->id)->isConfirmed());
    }

    public function test_rows_are_deleted_with_their_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        foreach ([$user, $other] as $owner) {
            $this->insertTwoFactor($owner);
            $this->insertRecoveryCode($owner);
            $this->insertChallenge($owner);
        }

        $user->delete();

        foreach (['user_two_factors', 'two_factor_recovery_codes', 'auth_challenges'] as $table) {
            $this->assertDatabaseMissing($table, ['user_id' => $user->id]);
            $this->assertDatabaseHas($table, ['user_id' => $other->id]);
        }
    }

    public function test_secret_is_encrypted_at_rest_and_hidden_from_serialization(): void
    {
        $user = User::factory()->create();
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $twoFactor = new UserTwoFactor;
        $twoFactor->forceFill([
            'user_id' => $user->id,
            'secret' => $secret,
            'setup_expires_at' => now()->addMinutes(10),
        ])->save();

        $stored = DB::table('user_two_factors')->where('user_id', $user->id)->value('secret');

        $this->assertIsString($stored);
        $this->assertStringNotContainsString($secret, $stored);
        $this->assertStringNotContainsString($secret, base64_decode($stored, true) ?: '');
        $this->assertSame($secret, UserTwoFactor::findOrFail($user->id)->secret);

        $fresh = UserTwoFactor::findOrFail($user->id);
        $this->assertArrayNotHasKey('secret', $fresh->toArray());
        $this->assertStringNotContainsString($secret, $fresh->toJson());
        $this->assertStringNotContainsString($stored, $fresh->toJson());

        $user->load('twoFactor');
        $this->assertStringNotContainsString($secret, $user->toJson());
    }

    public function test_hashes_are_hidden_from_serialization(): void
    {
        $user = User::factory()->create();
        $this->insertRecoveryCode($user, ['code_hash' => hash('sha256', 'recovery')]);
        $this->insertChallenge($user, ['token_hash' => hash('sha256', 'challenge')]);

        $code = TwoFactorRecoveryCode::query()->where('user_id', $user->id)->firstOrFail();
        $challenge = AuthChallenge::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertArrayNotHasKey('code_hash', $code->toArray());
        $this->assertArrayNotHasKey('token_hash', $challenge->toArray());
    }

    public function test_models_reject_mass_assignment(): void
    {
        foreach ([new UserTwoFactor, new TwoFactorRecoveryCode, new AuthChallenge] as $model) {
            try {
                $model->fill(['user_id' => 1]);

                $this->fail($model::class.' accepted mass assignment.');
            } catch (MassAssignmentException) {
                $this->assertSame([], $model->getAttributes());
            }
        }
    }

    public function test_migrations_down_drop_tables_and_up_restores_them(): void
    {
        foreach (self::MIGRATIONS as $path) {
            (require base_path($path))->down();
        }

        foreach (['user_two_factors', 'two_factor_recovery_codes', 'auth_challenges'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }

        foreach (array_reverse(self::MIGRATIONS) as $path) {
            (require base_path($path))->up();
        }

        foreach (['user_two_factors', 'two_factor_recovery_codes', 'auth_challenges'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertTwoFactor(User $user, array $overrides = []): void
    {
        DB::table('user_two_factors')->insert(array_merge([
            'user_id' => $user->id,
            'secret' => 'encrypted-placeholder',
            'setup_expires_at' => '2026-12-07 10:10:00+00',
            'confirmed_at' => null,
            'last_used_step' => null,
            'created_at' => '2026-12-07 10:00:00+00',
            'updated_at' => '2026-12-07 10:00:00+00',
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertRecoveryCode(User $user, array $overrides = []): void
    {
        DB::table('two_factor_recovery_codes')->insert(array_merge([
            'user_id' => $user->id,
            'code_hash' => hash('sha256', Str::random(26)),
            'created_at' => '2026-12-07 10:00:00+00',
            'used_at' => null,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertChallenge(User $user, array $overrides = []): void
    {
        DB::table('auth_challenges')->insert(array_merge([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'token_hash' => hash('sha256', Str::random(43)),
            'auth_version' => 0,
            'purpose' => AuthChallenge::PURPOSE_TWO_FACTOR_LOGIN,
            'attempts' => 0,
            'created_at' => '2026-12-07 10:00:00+00',
            'expires_at' => '2026-12-07 10:05:00+00',
            'consumed_at' => null,
        ], $overrides));
    }
}
