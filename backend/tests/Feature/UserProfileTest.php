<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsDatabaseRejections;
use Tests\TestCase;

class UserProfileTest extends TestCase
{
    use AssertsDatabaseRejections;
    use RefreshDatabase;

    public function test_user_and_profile_relationship_works_both_ways(): void
    {
        $user = User::factory()->withProfile()->create();

        $this->assertInstanceOf(UserProfile::class, $user->profile);
        $this->assertTrue($user->profile->user->is($user));
        $this->assertSame($user->id, $user->profile->user_id);
    }

    public function test_user_cannot_have_two_profiles(): void
    {
        $user = User::factory()->withProfile()->create();

        $this->assertDatabaseRejects(
            fn () => DB::table('user_profiles')->insert($this->rawProfileRow($user->id)),
            self::SQLSTATE_UNIQUE_VIOLATION,
            'Second profile for the same user was accepted.'
        );
    }

    public function test_foreign_key_rejects_profile_for_missing_user(): void
    {
        $this->assertDatabaseRejects(
            fn () => DB::table('user_profiles')->insert($this->rawProfileRow(999999)),
            self::SQLSTATE_FOREIGN_KEY_VIOLATION,
            'Profile for a non-existent user was accepted.'
        );
    }

    public function test_profile_is_deleted_with_user(): void
    {
        $user = User::factory()->withProfile()->create();
        $id = $user->id;

        $user->delete();

        $this->assertDatabaseMissing('user_profiles', ['user_id' => $id]);
    }

    public function test_timestamps_are_not_null_in_database(): void
    {
        $withoutCreated = User::factory()->create();
        $withoutUpdated = User::factory()->create();
        $withoutBoth = User::factory()->create();

        $this->assertDatabaseRejects(
            fn () => DB::table('user_profiles')->insert($this->rawProfileRow($withoutCreated->id, ['created_at' => null])),
            self::SQLSTATE_NOT_NULL_VIOLATION,
            'NULL created_at was accepted.'
        );
        $this->assertDatabaseRejects(
            fn () => DB::table('user_profiles')->insert($this->rawProfileRow($withoutUpdated->id, ['updated_at' => null])),
            self::SQLSTATE_NOT_NULL_VIOLATION,
            'NULL updated_at was accepted.'
        );
        $this->assertDatabaseRejects(
            fn () => DB::table('user_profiles')->insert(['user_id' => $withoutBoth->id]),
            self::SQLSTATE_NOT_NULL_VIOLATION,
            'Profile without timestamps was accepted.'
        );
    }

    public function test_eloquent_sets_timestamps_on_create(): void
    {
        $user = User::factory()->create();

        $profile = $user->profile()->create([])->refresh();

        $this->assertNotNull($profile->created_at);
        $this->assertNotNull($profile->updated_at);
    }

    public function test_json_collections_default_to_empty_arrays(): void
    {
        $user = User::factory()->create();
        DB::table('user_profiles')->insert($this->rawProfileRow($user->id));

        $profile = UserProfile::findOrFail($user->id);

        $this->assertSame([], $profile->allergies);
        $this->assertSame([], $profile->intolerances);
        $this->assertSame([], $profile->food_preferences);
        $this->assertSame([], $profile->food_restrictions);
        $this->assertNull($profile->diet_type);
        $this->assertNull($profile->daily_calorie_target);
    }

    public function test_new_model_instance_uses_empty_array_defaults(): void
    {
        $user = User::factory()->create();

        $profile = $user->profile()->create([])->refresh();

        $this->assertSame([], $profile->allergies);
        $this->assertSame([], $profile->food_restrictions);
    }

    public function test_collections_and_targets_are_cast(): void
    {
        $user = User::factory()->create();

        $profile = $user->profile()->create([
            'allergies' => ['peanuts'],
            'daily_calorie_target' => 2200,
            'protein_target_g' => 120.5,
        ])->refresh();

        $this->assertSame(['peanuts'], $profile->allergies);
        $this->assertSame(2200, $profile->daily_calorie_target);
        $this->assertSame('120.50', $profile->protein_target_g);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function jsonCollectionColumns(): array
    {
        return [
            'allergies' => ['allergies'],
            'intolerances' => ['intolerances'],
            'food_preferences' => ['food_preferences'],
            'food_restrictions' => ['food_restrictions'],
        ];
    }

    #[DataProvider('jsonCollectionColumns')]
    public function test_database_rejects_non_array_json(string $column): void
    {
        foreach (['{}', '"text"', '5', 'null'] as $invalid) {
            $user = User::factory()->create();

            $this->assertDatabaseRejects(
                fn () => DB::table('user_profiles')->insert($this->rawProfileRow($user->id, [$column => $invalid])),
                self::SQLSTATE_CHECK_VIOLATION,
                "Non-array JSON {$invalid} was accepted for {$column}."
            );
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonNegativeTargets(): array
    {
        return [
            'protein' => ['protein_target_g'],
            'carbohydrate' => ['carbohydrate_target_g'],
            'fat' => ['fat_target_g'],
        ];
    }

    #[DataProvider('nonNegativeTargets')]
    public function test_database_rejects_negative_macro_targets_but_accepts_zero(string $column): void
    {
        $user = User::factory()->create();

        $this->assertDatabaseRejects(
            fn () => DB::table('user_profiles')->insert($this->rawProfileRow($user->id, [$column => -0.01])),
            self::SQLSTATE_CHECK_VIOLATION,
            "Negative {$column} was accepted."
        );

        DB::table('user_profiles')->insert($this->rawProfileRow($user->id, [$column => 0]));

        $this->assertDatabaseHas('user_profiles', ['user_id' => $user->id]);
    }

    public function test_database_rejects_non_positive_calorie_target(): void
    {
        $zero = User::factory()->create();
        $negative = User::factory()->create();

        $this->assertDatabaseRejects(
            fn () => DB::table('user_profiles')->insert($this->rawProfileRow($zero->id, ['daily_calorie_target' => 0])),
            self::SQLSTATE_CHECK_VIOLATION,
            'Zero calorie target was accepted.'
        );
        $this->assertDatabaseRejects(
            fn () => DB::table('user_profiles')->insert($this->rawProfileRow($negative->id, ['daily_calorie_target' => -100])),
            self::SQLSTATE_CHECK_VIOLATION,
            'Negative calorie target was accepted.'
        );
    }

    public function test_user_id_is_protected_from_mass_assignment(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $profile = $owner->profile()->create(['user_id' => $other->id])->refresh();

        $this->assertSame($owner->id, $profile->user_id);
    }
}
