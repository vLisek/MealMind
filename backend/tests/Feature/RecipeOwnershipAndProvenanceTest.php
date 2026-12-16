<?php

namespace Tests\Feature;

use App\Enums\RecipeOwnerType;
use App\Enums\RecipeSource;
use App\Enums\RecipeVisibility;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AssertsDatabaseRejections;
use Tests\TestCase;

class RecipeOwnershipAndProvenanceTest extends TestCase
{
    use AssertsDatabaseRejections, RefreshDatabase;

    public function test_user_and_system_recipes_respect_defaults_and_relations(): void
    {
        $user = User::factory()->create();

        $userRecipe = $user->recipes()->create([
            'title' => 'Domowa owsianka',
            'preparation_time_minutes' => 0,
            'servings' => null,
        ]);

        $freshUserRecipe = $userRecipe->fresh();
        $this->assertSame(RecipeOwnerType::User, $freshUserRecipe->owner_type);
        $this->assertSame(RecipeVisibility::Private, $freshUserRecipe->visibility);
        $this->assertSame(RecipeSource::Manual, $freshUserRecipe->source);
        $this->assertSame(0, $freshUserRecipe->preparation_time_minutes);
        $this->assertNull($freshUserRecipe->servings);
        $this->assertSame($user->id, $freshUserRecipe->user?->id);
        $this->assertTrue($user->recipes->contains($freshUserRecipe));

        $systemRecipe = Recipe::factory()
            ->system()
            ->imported('52772')
            ->incomplete()
            ->create();

        $freshSystemRecipe = $systemRecipe->fresh();
        $this->assertSame(RecipeOwnerType::System, $freshSystemRecipe->owner_type);
        $this->assertNull($freshSystemRecipe->user_id);
        $this->assertSame(RecipeVisibility::Public, $freshSystemRecipe->visibility);
        $this->assertNull($freshSystemRecipe->preparation_time_minutes);
        $this->assertNull($freshSystemRecipe->servings);
    }

    public function test_ownership_visibility_servings_time_and_metadata_constraints(): void
    {
        $user = User::factory()->create();

        $this->assertDatabaseRejects(function (): void {
            DB::table('recipes')->insert([
                'user_id' => null,
                'owner_type' => 'user',
                'title' => 'Orphan User Recipe',
                'visibility' => 'private',
                'source' => 'manual',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'User recipe with NULL user_id must be rejected.');

        $this->assertDatabaseRejects(function () use ($user): void {
            DB::table('recipes')->insert([
                'user_id' => $user->id,
                'owner_type' => 'system',
                'title' => 'System Recipe With Owner',
                'visibility' => 'public',
                'source' => 'themealdb',
                'external_id' => '90001',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'System recipe with user_id must be rejected.');

        $this->assertDatabaseRejects(function (): void {
            DB::table('recipes')->insert([
                'user_id' => null,
                'owner_type' => 'system',
                'title' => 'Private System Recipe',
                'visibility' => 'private',
                'source' => 'themealdb',
                'external_id' => '90002',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Private system recipe must be rejected.');

        foreach ([0, -2] as $invalidServings) {
            $this->assertDatabaseRejects(function () use ($user, $invalidServings): void {
                DB::table('recipes')->insert([
                    'user_id' => $user->id,
                    'owner_type' => 'user',
                    'title' => 'Bad Servings',
                    'servings' => $invalidServings,
                    'visibility' => 'private',
                    'source' => 'manual',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }, self::SQLSTATE_CHECK_VIOLATION, "Servings [{$invalidServings}] must be rejected.");
        }

        $this->assertDatabaseRejects(function () use ($user): void {
            DB::table('recipes')->insert([
                'user_id' => $user->id,
                'owner_type' => 'user',
                'title' => 'Negative Time',
                'preparation_time_minutes' => -1,
                'visibility' => 'private',
                'source' => 'manual',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Negative preparation_time_minutes must be rejected.');

        $this->assertDatabaseRejects(function () use ($user): void {
            DB::table('recipes')->insert([
                'user_id' => $user->id,
                'owner_type' => 'user',
                'title' => 'Non Object Metadata',
                'visibility' => 'private',
                'source' => 'manual',
                'source_metadata' => '["not-an-object"]',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Non-object JSONB source_metadata must be rejected.');
    }

    public function test_mass_assignment_cannot_modify_ownership_or_provenance_fields(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $systemRecipe = Recipe::factory()->system()->imported('52772')->create();
        $recipe = Recipe::factory()->for($owner)->create();

        $recipe->fill([
            'user_id' => $attacker->id,
            'owner_type' => RecipeOwnerType::System,
            'source' => RecipeSource::TheMealDb,
            'external_id' => '52772',
            'source_recipe_id' => $systemRecipe->id,
            'title' => 'Updated Title',
        ]);
        $recipe->save();

        $fresh = $recipe->fresh();
        $this->assertSame('Updated Title', $fresh->title);
        $this->assertSame($owner->id, $fresh->user_id);
        $this->assertSame(RecipeOwnerType::User, $fresh->owner_type);
        $this->assertSame(RecipeSource::Manual, $fresh->source);
        $this->assertNull($fresh->external_id);
        $this->assertNull($fresh->source_recipe_id);
    }

    public function test_imported_recipes_uniqueness_copies_and_source_deletion_behavior(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $systemRecipe = Recipe::factory()
            ->system()
            ->imported('52772')
            ->create();

        $this->assertDatabaseRejects(function (): void {
            DB::table('recipes')->insert([
                'user_id' => null,
                'owner_type' => 'system',
                'title' => 'Duplicate System Import',
                'visibility' => 'public',
                'source' => 'themealdb',
                'external_id' => '52772',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Duplicate system recipe for (source, external_id) must be rejected.');

        $copyA = Recipe::factory()
            ->for($userA)
            ->private()
            ->imported('52772', $systemRecipe)
            ->create();

        $copyB = Recipe::factory()
            ->for($userB)
            ->private()
            ->imported('52772', $systemRecipe)
            ->create();

        $this->assertSame($systemRecipe->id, $copyA->sourceRecipe?->id);
        $this->assertSame($systemRecipe->id, $copyB->sourceRecipe?->id);
        $this->assertCount(2, $systemRecipe->copies);

        $this->assertDatabaseRejects(function () use ($userA, $systemRecipe): void {
            DB::table('recipes')->insert([
                'user_id' => $userA->id,
                'owner_type' => 'user',
                'title' => 'Duplicate User Copy',
                'visibility' => 'private',
                'source' => 'themealdb',
                'external_id' => '52772',
                'source_recipe_id' => $systemRecipe->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Duplicate imported copy for the same user must be rejected.');

        $this->assertDatabaseRejects(function () use ($copyA): void {
            DB::table('recipes')
                ->where('id', $copyA->id)
                ->update(['source_recipe_id' => $copyA->id]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Self-referencing source_recipe_id must be rejected.');

        $this->assertDatabaseRejects(function () use ($userA): void {
            DB::table('recipes')->insert([
                'user_id' => $userA->id,
                'owner_type' => 'user',
                'title' => 'Manual With External Id',
                'visibility' => 'private',
                'source' => 'manual',
                'external_id' => 'should-fail',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Manual recipe with external_id must be rejected.');

        $this->assertDatabaseRejects(function () use ($userA): void {
            DB::table('recipes')->insert([
                'user_id' => $userA->id,
                'owner_type' => 'user',
                'title' => 'Imported Without External Id',
                'visibility' => 'private',
                'source' => 'themealdb',
                'external_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Imported recipe without external_id must be rejected.');

        // Deleting catalog source recipe preserves user copies and keeps external_id duplicate protection
        $systemRecipe->delete();

        $freshCopyA = $copyA->fresh();
        $freshCopyB = $copyB->fresh();
        $this->assertNotNull($freshCopyA);
        $this->assertNotNull($freshCopyB);
        $this->assertNull($freshCopyA->source_recipe_id);
        $this->assertSame(RecipeSource::TheMealDb, $freshCopyA->source);
        $this->assertSame('52772', $freshCopyA->external_id);

        $this->assertDatabaseRejects(function () use ($userA): void {
            DB::table('recipes')->insert([
                'user_id' => $userA->id,
                'owner_type' => 'user',
                'title' => 'Re-imported Duplicate After Source Deletion',
                'visibility' => 'private',
                'source' => 'themealdb',
                'external_id' => '52772',
                'source_recipe_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'User duplicate protection must persist after source deletion.');
    }
}
