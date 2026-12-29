<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\Unit;
use Database\Seeders\RecipeCategorySeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithRecipeApi;
use Tests\TestCase;

class RecipeAuthorizationAndScalingTest extends TestCase
{
    use InteractsWithRecipeApi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UnitSeeder::class);
        $this->seed(RecipeCategorySeeder::class);
    }

    public function test_unauthenticated_requests_are_rejected_with_401(): void
    {
        $publicRecipe = Recipe::factory()->public()->create(['servings' => 2]);
        $privateRecipe = Recipe::factory()->private()->create(['servings' => 2]);

        // Protected dictionaries, cookbook CRUD and personalized endpoints always require JWT
        $this->getJson('/api/units')->assertUnauthorized();
        $this->getJson('/api/recipe-tags')->assertUnauthorized();
        $this->getJson('/api/recipes')->assertUnauthorized();
        $this->postJson('/api/recipes', [])->assertUnauthorized();
        $this->patchJson("/api/recipes/{$publicRecipe->id}", ['title' => 'Nowy'])->assertUnauthorized();
        $this->deleteJson("/api/recipes/{$publicRecipe->id}")->assertUnauthorized();
        $this->getJson("/api/recipes/{$publicRecipe->id}/compatibility")->assertUnauthorized();

        // Shared public read endpoints allow guests for public resources and hide private ones with 404
        $this->getJson('/api/recipe-categories')->assertOk();
        $this->getJson('/api/recipes/public')->assertOk();
        $this->getJson('/api/recipes/public/tags')->assertOk();
        $this->getJson("/api/recipes/{$publicRecipe->id}")->assertOk();
        $this->getJson("/api/recipes/{$publicRecipe->id}/scaled?servings=2")->assertOk();
        $this->getJson("/api/recipes/{$privateRecipe->id}")->assertNotFound();
        $this->getJson("/api/recipes/{$privateRecipe->id}/scaled?servings=2")->assertNotFound();

        // Invalid Bearer token must return 401 instead of falling back to guest mode
        $invalidHeaders = ['Authorization' => 'Bearer invalid.token.value'];
        $this->withHeaders($invalidHeaders)->getJson('/api/recipe-categories')->assertUnauthorized();
        $this->withHeaders($invalidHeaders)->getJson('/api/recipes/public')->assertUnauthorized();
        $this->withHeaders($invalidHeaders)->getJson('/api/recipes/public/tags')->assertUnauthorized();
        $this->withHeaders($invalidHeaders)->getJson("/api/recipes/{$publicRecipe->id}")->assertUnauthorized();
        $this->withHeaders($invalidHeaders)->getJson("/api/recipes/{$publicRecipe->id}/scaled?servings=2")->assertUnauthorized();
    }

    public function test_private_recipes_are_isolated_from_other_users_and_admins_with_404(): void
    {
        $owner = $this->createApiUser();
        $otherUser = $this->createApiUser();
        $admin = $this->createApiUser(admin: true);

        $privateRecipe = Recipe::factory()->for($owner)->private()->create(['servings' => 2]);

        foreach ([$otherUser, $admin] as $actor) {
            $headers = $this->bearerHeaders($actor);

            $this->withHeaders($headers)->getJson("/api/recipes/{$privateRecipe->id}")->assertNotFound();
            $this->withHeaders($headers)->getJson("/api/recipes/{$privateRecipe->id}/scaled?servings=4")->assertNotFound();
            $this->withHeaders($headers)->patchJson("/api/recipes/{$privateRecipe->id}", ['title' => 'Przejęty'])->assertNotFound();
            $this->withHeaders($headers)->deleteJson("/api/recipes/{$privateRecipe->id}")->assertNotFound();
        }

        $this->assertDatabaseHas('recipes', [
            'id' => $privateRecipe->id,
            'user_id' => $owner->id,
        ]);
    }

    public function test_public_and_system_recipes_are_readable_but_cannot_be_modified_by_non_owners(): void
    {
        $owner = $this->createApiUser();
        $otherUser = $this->createApiUser();
        $admin = $this->createApiUser(admin: true);

        $publicRecipe = Recipe::factory()->for($owner)->public()->create(['servings' => 2]);
        $systemRecipe = Recipe::factory()->system()->imported('52772')->create(['servings' => 4]);

        foreach ([$otherUser, $admin] as $actor) {
            $headers = $this->bearerHeaders($actor);

            $this->withHeaders($headers)->getJson("/api/recipes/{$publicRecipe->id}")
                ->assertOk()
                ->assertJsonPath('data.is_owner', false);
            $this->withHeaders($headers)->getJson("/api/recipes/{$publicRecipe->id}/scaled?servings=6")->assertOk();
            $this->withHeaders($headers)->patchJson("/api/recipes/{$publicRecipe->id}", ['title' => 'Zmieniony'])->assertForbidden();
            $this->withHeaders($headers)->deleteJson("/api/recipes/{$publicRecipe->id}")->assertForbidden();

            $this->withHeaders($headers)->getJson("/api/recipes/{$systemRecipe->id}")
                ->assertOk()
                ->assertJsonPath('data.is_owner', false);
            $this->withHeaders($headers)->patchJson("/api/recipes/{$systemRecipe->id}", ['title' => 'Zmieniony'])->assertForbidden();
            $this->withHeaders($headers)->deleteJson("/api/recipes/{$systemRecipe->id}")->assertForbidden();
        }

        $this->withHeaders($this->bearerHeaders($owner))
            ->getJson("/api/recipes/{$publicRecipe->id}")
            ->assertOk()
            ->assertJsonPath('data.is_owner', true);
    }

    public function test_scaling_endpoint_uses_recipe_scaler_without_modifying_stored_data(): void
    {
        $owner = $this->createApiUser();
        $headers = $this->bearerHeaders($owner);

        $flour = Ingredient::factory()->create(['name' => 'Mąka']);
        $sugar = Ingredient::factory()->create(['name' => 'Cukier']);
        $gram = Unit::query()->where('code', 'g')->firstOrFail();

        $recipe = Recipe::factory()->for($owner)->create(['servings' => 4]);
        $row1 = $recipe->ingredients()->create([
            'ingredient_id' => $flour->id,
            'unit_id' => $gram->id,
            'quantity' => '200.000000',
            'position' => 1,
        ]);
        $row2 = $recipe->ingredients()->create([
            'ingredient_id' => $sugar->id,
            'unit_id' => $gram->id,
            'quantity' => '10.000000',
            'position' => 2,
        ]);
        $row3 = $recipe->ingredients()->create([
            'ingredient_id' => null,
            'unit_id' => null,
            'quantity' => null,
            'source_ingredient_name' => 'Przyprawy',
            'source_quantity_text' => 'Do smaku',
            'position' => 3,
        ]);

        // Scale from 4 -> 6 servings (factor 1.5)
        $response = $this->withHeaders($headers)->getJson("/api/recipes/{$recipe->id}/scaled?servings=6");
        $response->assertOk();

        $this->assertSame(4, $response->json('data.base_servings'));
        $this->assertSame(6, $response->json('data.target_servings'));
        $this->assertSame('1.500000', $response->json('data.factor'));
        $this->assertNull($response->json('data.failure'));

        $this->assertSame('200.000000', $response->json('data.ingredients.0.source_quantity'));
        $this->assertSame('300.000000', $response->json('data.ingredients.0.scaled_quantity'));
        $this->assertSame('15.000000', $response->json('data.ingredients.1.scaled_quantity'));
        $this->assertNull($response->json('data.ingredients.2.scaled_quantity'));
        $this->assertSame('missing_quantity', $response->json('data.ingredients.2.failure'));

        // Original DB values must remain completely unchanged
        $this->assertSame(4, $recipe->fresh()->servings);
        $this->assertSame('200.000000', $row1->fresh()->quantity);
        $this->assertSame('10.000000', $row2->fresh()->quantity);
        $this->assertNull($row3->fresh()->quantity);

        // Recipe without base servings reports missing_servings gracefully
        $incompleteRecipe = Recipe::factory()->for($owner)->incomplete()->create();
        $this->withHeaders($headers)
            ->getJson("/api/recipes/{$incompleteRecipe->id}/scaled?servings=3")
            ->assertOk()
            ->assertJsonPath('data.failure', 'missing_servings')
            ->assertJsonPath('data.ingredients', []);

        // Validation of servings query parameter
        $this->withHeaders($headers)->getJson("/api/recipes/{$recipe->id}/scaled")->assertStatus(422);
        $this->withHeaders($headers)->getJson("/api/recipes/{$recipe->id}/scaled?servings=0")->assertStatus(422);
        $this->withHeaders($headers)->getJson("/api/recipes/{$recipe->id}/scaled?servings=101")->assertStatus(422);
        $this->withHeaders($headers)->getJson("/api/recipes/{$recipe->id}/scaled?servings=2&extra=1")->assertStatus(422);
    }
}
