<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\UserProfile;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DevelopmentUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class UserFactoryAndSeederTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_PASSWORD = 'seeder-test-password-123';

    protected function tearDown(): void
    {
        unset($_ENV['DEV_SEED_PASSWORD'], $_SERVER['DEV_SEED_PASSWORD']);

        parent::tearDown();
    }

    private function setSeedPassword(?string $value): void
    {
        if ($value === null) {
            unset($_ENV['DEV_SEED_PASSWORD'], $_SERVER['DEV_SEED_PASSWORD']);

            return;
        }

        $_ENV['DEV_SEED_PASSWORD'] = $value;
        $_SERVER['DEV_SEED_PASSWORD'] = $value;
    }

    public function test_user_factory_creates_verified_standard_user_by_default(): void
    {
        $user = User::factory()->create()->refresh();

        $this->assertSame(UserRole::User, $user->role);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->profile);
    }

    public function test_unverified_state_is_preserved(): void
    {
        $user = User::factory()->unverified()->create();

        $this->assertNull($user->email_verified_at);
    }

    public function test_user_factory_can_create_user_with_profile(): void
    {
        $user = User::factory()->withProfile()->create();

        $this->assertDatabaseCount('user_profiles', 1);
        $this->assertTrue($user->profile->user->is($user));
    }

    public function test_user_profile_factory_creates_valid_profile_and_empty_state(): void
    {
        $profile = UserProfile::factory()->create();
        $empty = UserProfile::factory()->empty()->create();

        $this->assertIsArray($profile->refresh()->allergies);
        $this->assertGreaterThan(0, $profile->daily_calorie_target);
        $this->assertSame([], $empty->refresh()->allergies);
        $this->assertNull($empty->daily_calorie_target);
    }

    public function test_user_profile_factory_can_be_attached_to_existing_user(): void
    {
        $user = User::factory()->create();

        $profile = UserProfile::factory()->for($user)->create();

        $this->assertSame($user->id, $profile->user_id);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_development_seeder_creates_admin_and_user_with_profiles_in_local(): void
    {
        $this->app['env'] = 'local';
        $this->setSeedPassword(self::TEST_PASSWORD);

        $this->seed(DevelopmentUserSeeder::class);

        $admin = User::where('email', DevelopmentUserSeeder::ADMIN_EMAIL)->firstOrFail();
        $user = User::where('email', DevelopmentUserSeeder::USER_EMAIL)->firstOrFail();

        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertSame(UserRole::User, $user->role);
        $this->assertNotNull($admin->profile);
        $this->assertNotNull($user->profile);
        $this->assertTrue(Hash::check(self::TEST_PASSWORD, $admin->password));
    }

    public function test_development_seeder_is_idempotent(): void
    {
        $this->app['env'] = 'local';
        $this->setSeedPassword(self::TEST_PASSWORD);

        $this->seed(DevelopmentUserSeeder::class);
        $this->seed(DevelopmentUserSeeder::class);

        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('user_profiles', 2);
    }

    public function test_development_seeder_refuses_to_run_outside_local(): void
    {
        $this->setSeedPassword(self::TEST_PASSWORD);

        foreach (['testing', 'staging', 'production'] as $environment) {
            $this->app['env'] = $environment;

            try {
                // Wywołanie bezpośrednie: komenda db:seed ma własny prompt w produkcji.
                $this->app->make(DevelopmentUserSeeder::class)->run();
                $this->fail("Seeder ran in the {$environment} environment.");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('local', $e->getMessage());
            }
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_development_seeder_requires_password_from_environment(): void
    {
        $this->app['env'] = 'local';
        $this->setSeedPassword(null);

        $this->expectException(RuntimeException::class);

        try {
            $this->seed(DevelopmentUserSeeder::class);
        } finally {
            $this->assertDatabaseCount('users', 0);
        }
    }

    public function test_development_seeder_does_not_modify_or_promote_existing_accounts(): void
    {
        $this->app['env'] = 'local';
        $this->setSeedPassword(self::TEST_PASSWORD);

        $existing = User::factory()->create(['email' => DevelopmentUserSeeder::ADMIN_EMAIL]);
        $originalHash = $existing->password;

        $this->seed(DevelopmentUserSeeder::class);

        $existing->refresh();
        $this->assertSame(UserRole::User, $existing->role);
        $this->assertSame($originalHash, $existing->password);
    }

    public function test_default_database_seeder_never_creates_administrators(): void
    {
        $this->app['env'] = 'local';
        $this->setSeedPassword(self::TEST_PASSWORD);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, User::where('role', UserRole::Admin->value)->count());
        $this->assertDatabaseMissing('users', ['email' => DevelopmentUserSeeder::ADMIN_EMAIL]);
    }

    public function test_default_database_seeder_creates_user_with_profile(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'test@example.com')->firstOrFail();

        $this->assertSame(UserRole::User, $user->role);
        $this->assertNotNull($user->profile);
        $this->assertDatabaseCount('user_profiles', 1);
    }
}
