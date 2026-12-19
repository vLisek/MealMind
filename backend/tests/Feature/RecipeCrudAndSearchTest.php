<?php

namespace Tests\Feature;

use App\Enums\RecipeOwnerType;
use App\Enums\RecipeSource;
use App\Enums\RecipeVisibility;
use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\RecipeCategory;
use App\Models\RecipeStep;
use App\Models\RecipeTag;
use App\Models\Unit;
use App\Services\Recipes\RecipeTagResolver;
use Database\Seeders\RecipeCategorySeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\InteractsWithRecipeApi;
use Tests\TestCase;

class RecipeCrudAndSearchTest extends TestCase
{
    use InteractsWithRecipeApi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UnitSeeder::class);
        $this->seed(RecipeCategorySeeder::class);
    }

    public function test_dictionary_endpoints_return_active_units_categories_and_filtered_tags(): void
    {
        $user = $this->createApiUser();
        $headers = $this->bearerHeaders($user);

        Unit::factory()->inactive()->create(['code' => 'inactive_unit_test']);
        RecipeTag::factory()->create(['name' => 'Szybkie', 'slug' => 'szybkie']);
        RecipeTag::factory()->create(['name' => 'Świąteczne', 'slug' => 'swiateczne']);

        $unitsResponse = $this->withHeaders($headers)->getJson('/api/units?dimension=mass');
        $unitsResponse->assertOk();
        $codes = collect($unitsResponse->json('data.items'))->pluck('code')->all();
        $this->assertContains('g', $codes);
        $this->assertContains('kg', $codes);
        $this->assertNotContains('ml', $codes);
        $this->assertNotContains('inactive_unit_test', $codes);

        $this->withHeaders($headers)->getJson('/api/units?unknown=1')->assertStatus(422);

        $categoriesResponse = $this->withHeaders($headers)->getJson('/api/recipe-categories');
        $categoriesResponse->assertOk();
        $slugs = collect($categoriesResponse->json('data.items'))->pluck('slug')->all();
        $this->assertContains('obiady', $slugs);
        $this->assertContains('sniadania', $slugs);

        $tagsResponse = $this->withHeaders($headers)->getJson('/api/recipe-tags?q=swiateczne&limit=5');
        $tagsResponse->assertOk();
        $this->assertSame(['swiateczne'], collect($tagsResponse->json('data.items'))->pluck('slug')->all());

        $this->withHeaders($headers)->getJson('/api/recipe-tags?limit=100')->assertStatus(422);
    }

    public function test_user_can_create_view_update_and_delete_own_recipe_with_unit_normalization(): void
    {
        $user = $this->createApiUser();
        $headers = $this->bearerHeaders($user);

        $flour = Ingredient::factory()->create(['name' => 'Mąka pszenna', 'normalized_name' => 'maka pszenna']);
        $salt = Ingredient::factory()->create(['name' => 'Sól', 'normalized_name' => 'sol']);
        $milk = Ingredient::factory()->create(['name' => 'Mleko', 'normalized_name' => 'mleko']);

        $kg = Unit::query()->where('code', 'kg')->firstOrFail();
        $gram = Unit::query()->where('code', 'g')->firstOrFail();
        $pinch = Unit::query()->where('code', 'pinch')->firstOrFail();
        $tbsp = Unit::query()->where('code', 'tbsp')->firstOrFail();
        $ml = Unit::query()->where('code', 'ml')->firstOrFail();
        $category = RecipeCategory::query()->where('slug', 'sniadania')->firstOrFail();

        $createResponse = $this->withHeaders($headers)->postJson('/api/recipes', [
            'title' => 'Naleśniki domowe',
            'description' => "Klasyczne naleśniki.\nIdealne na śniadanie.",
            'preparation_time_minutes' => 25,
            'servings' => 4,
            'category_id' => $category->id,
            'visibility' => 'public',
            'tags' => ['Szybkie', 'Na słodko'],
            'ingredients' => [
                [
                    'ingredient_id' => $flour->id,
                    'unit_id' => $kg->id,
                    'quantity' => '0.25',
                    'notes' => 'Przesiana',
                ],
                [
                    'ingredient_id' => $salt->id,
                    'unit_id' => $pinch->id,
                    'quantity' => '1',
                ],
                [
                    'ingredient_id' => $milk->id,
                    'unit_id' => $tbsp->id,
                    'quantity' => '2.5',
                ],
            ],
            'steps' => [
                ['instruction' => 'Wymieszaj składniki na gładkie ciasto.'],
                ['instruction' => 'Smaż cienkie placki z obu stron.'],
            ],
        ]);

        $createResponse->assertCreated();
        $recipeId = (int) $createResponse->json('data.id');

        $this->assertSame('Naleśniki domowe', $createResponse->json('data.title'));
        $this->assertSame('public', $createResponse->json('data.visibility'));
        $this->assertSame('user', $createResponse->json('data.owner_type'));
        $this->assertSame('manual', $createResponse->json('data.source'));
        $this->assertSame(3, $createResponse->json('data.ingredients_count'));
        $this->assertSame(2, $createResponse->json('data.steps_count'));

        // Verify #46 unit normalization: kg -> g (250.000000), pinch -> null (not blocking), tbsp -> ml (37.500000)
        $ingredients = $createResponse->json('data.ingredients');
        $this->assertSame('0.250000', $ingredients[0]['quantity']);
        $this->assertSame('250.000000', $ingredients[0]['normalized_quantity']);
        $this->assertSame($gram->id, $ingredients[0]['normalized_unit']['id']);
        $this->assertTrue($ingredients[0]['is_normalized']);

        $this->assertSame('1.000000', $ingredients[1]['quantity']);
        $this->assertNull($ingredients[1]['normalized_quantity']);
        $this->assertNull($ingredients[1]['normalized_unit']);
        $this->assertFalse($ingredients[1]['is_normalized']);

        $this->assertSame('37.500000', $ingredients[2]['normalized_quantity']);
        $this->assertSame($ml->id, $ingredients[2]['normalized_unit']['id']);

        // Owner is always derived from authenticated JWT
        $stored = Recipe::query()->findOrFail($recipeId);
        $this->assertSame($user->id, $stored->user_id);
        $this->assertSame(RecipeOwnerType::User, $stored->owner_type);
        $this->assertSame(RecipeSource::Manual, $stored->source);

        // Partial PATCH updates title, visibility and reorders steps while preserving untouched fields
        $patchResponse = $this->withHeaders($headers)->patchJson("/api/recipes/{$recipeId}", [
            'title' => 'Naleśniki z patelni',
            'visibility' => 'private',
            'steps' => [
                ['instruction' => 'Rozgrzej patelnię z odrobiną oleju.'],
                ['instruction' => 'Wymieszaj składniki na gładkie ciasto.'],
                ['instruction' => 'Smaż z obu stron na złoto.'],
            ],
            'tags' => ['Na słodko', 'Bez cukru'],
        ]);

        $patchResponse->assertOk();
        $this->assertSame('Naleśniki z patelni', $patchResponse->json('data.title'));
        $this->assertSame('private', $patchResponse->json('data.visibility'));
        $this->assertSame(4, $patchResponse->json('data.servings'));
        $this->assertSame($category->id, $patchResponse->json('data.category.id'));
        $this->assertSame([1, 2, 3], collect($patchResponse->json('data.steps'))->pluck('position')->all());
        $this->assertSame(
            'Rozgrzej patelnię z odrobiną oleju.',
            $patchResponse->json('data.steps.0.instruction')
        );
        $this->assertSame(
            ['bez-cukru', 'na-slodko'],
            collect($patchResponse->json('data.tags'))->pluck('slug')->sort()->values()->all()
        );

        // Show returns updated details
        $this->withHeaders($headers)
            ->getJson("/api/recipes/{$recipeId}")
            ->assertOk()
            ->assertJsonPath('data.title', 'Naleśniki z patelni');

        // Delete removes recipe and dependent records
        $this->withHeaders($headers)
            ->deleteJson("/api/recipes/{$recipeId}")
            ->assertOk()
            ->assertJsonPath('data.success', true);

        $this->assertDatabaseMissing('recipes', ['id' => $recipeId]);
        $this->assertDatabaseMissing('recipe_ingredients', ['recipe_id' => $recipeId]);
        $this->assertDatabaseMissing('recipe_steps', ['recipe_id' => $recipeId]);
        $this->assertDatabaseMissing('recipe_tag', ['recipe_id' => $recipeId]);
    }

    public function test_failed_recipe_save_rolls_back_entire_transaction(): void
    {
        $user = $this->createApiUser();
        $headers = $this->bearerHeaders($user);
        $ingredient = Ingredient::factory()->create();
        $gram = Unit::query()->where('code', 'g')->firstOrFail();

        RecipeStep::creating(function (): void {
            throw new RuntimeException('Simulated step persistence failure');
        });

        try {
            $response = $this->withHeaders($headers)->postJson('/api/recipes', [
                'title' => 'Przepis który nie powinien się zapisać',
                'servings' => 2,
                'tags' => ['Transakcja'],
                'ingredients' => [
                    [
                        'ingredient_id' => $ingredient->id,
                        'unit_id' => $gram->id,
                        'quantity' => '100',
                    ],
                ],
                'steps' => [
                    ['instruction' => 'Pierwszy krok.'],
                ],
            ]);

            $response->assertStatus(500);
        } finally {
            RecipeStep::flushEventListeners();
        }

        $this->assertDatabaseCount('recipes', 0);
        $this->assertDatabaseCount('recipe_ingredients', 0);
        $this->assertDatabaseCount('recipe_steps', 0);
        $this->assertDatabaseCount('recipe_tag', 0);
    }

    public function test_ingredient_validation_blocks_inactive_and_descriptive_for_new_rows_but_preserves_existing_on_patch(): void
    {
        $user = $this->createApiUser();
        $headers = $this->bearerHeaders($user);

        $activeIngredient = Ingredient::factory()->create();
        $inactiveIngredient = Ingredient::factory()->inactive()->create();
        $otherInactiveIngredient = Ingredient::factory()->inactive()->create();
        $activeUnit = Unit::query()->where('code', 'g')->firstOrFail();
        $inactiveUnit = Unit::factory()->inactive()->create(['code' => 'legacy_spoon']);

        // Create rejects inactive ingredient, inactive unit, zero quantity, unknown/ownership fields
        $this->withHeaders($headers)->postJson('/api/recipes', [
            'title' => 'Test walidacji',
            'servings' => 2,
            'user_id' => 999,
            'owner_type' => 'system',
            'ingredients' => [
                [
                    'ingredient_id' => $inactiveIngredient->id,
                    'unit_id' => $inactiveUnit->id,
                    'quantity' => '0',
                ],
            ],
            'steps' => [
                ['instruction' => 'Krok 1'],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors([
            'user_id',
            'owner_type',
            'ingredients.0.ingredient_id',
            'ingredients.0.unit_id',
            'ingredients.0.quantity',
        ], 'error.details');

        // Existing recipe with legacy inactive ingredient, inactive unit and an off-catalog descriptive row
        $recipe = Recipe::factory()->for($user)->create(['servings' => 2]);
        $legacyRow = $recipe->ingredients()->create([
            'ingredient_id' => $inactiveIngredient->id,
            'unit_id' => $inactiveUnit->id,
            'quantity' => '50.000000',
            'position' => 1,
        ]);
        $descriptiveRow = $recipe->ingredients()->create([
            'ingredient_id' => null,
            'unit_id' => null,
            'quantity' => null,
            'source_ingredient_name' => 'Domowa mieszanka ziół',
            'source_quantity_text' => 'Do smaku',
            'position' => 2,
        ]);
        $recipe->steps()->create(['position' => 1, 'instruction' => 'Wymieszaj.']);

        // PATCH preserving existing legacy + descriptive rows by id AND adding a new active row succeeds
        $this->withHeaders($headers)->patchJson("/api/recipes/{$recipe->id}", [
            'ingredients' => [
                [
                    'id' => $legacyRow->id,
                    'ingredient_id' => $inactiveIngredient->id,
                    'unit_id' => $inactiveUnit->id,
                    'quantity' => '75',
                ],
                [
                    'id' => $descriptiveRow->id,
                    'ingredient_id' => null,
                    'unit_id' => null,
                    'quantity' => null,
                    'source_ingredient_name' => 'Domowa mieszanka ziół',
                    'source_quantity_text' => 'Do smaku',
                ],
                [
                    'ingredient_id' => $activeIngredient->id,
                    'unit_id' => $activeUnit->id,
                    'quantity' => '100',
                ],
            ],
        ])->assertOk()->assertJsonPath('data.ingredients_count', 3);

        // PATCH cannot bypass validation: adding a new inactive/descriptive row or swapping to another inactive product fails
        $this->withHeaders($headers)->patchJson("/api/recipes/{$recipe->id}", [
            'ingredients' => [
                [
                    'ingredient_id' => $otherInactiveIngredient->id,
                    'unit_id' => $activeUnit->id,
                    'quantity' => '10',
                ],
                [
                    'ingredient_id' => null,
                    'unit_id' => null,
                    'quantity' => null,
                    'source_ingredient_name' => 'Nowy składnik spoza katalogu',
                ],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors([
            'ingredients.0.ingredient_id',
            'ingredients.1.ingredient_id',
            'ingredients.1.source_ingredient_name',
        ], 'error.details');
    }

    public function test_tags_reject_empty_slugs_and_collisions_and_resolver_is_idempotent(): void
    {
        $user = $this->createApiUser();
        $headers = $this->bearerHeaders($user);
        $ingredient = Ingredient::factory()->create();
        $gram = Unit::query()->where('code', 'g')->firstOrFail();

        $this->withHeaders($headers)->postJson('/api/recipes', [
            'title' => 'Test tagów',
            'servings' => 2,
            'tags' => ['!!!', 'Szybkie', 'szybkie'],
            'ingredients' => [
                ['ingredient_id' => $ingredient->id, 'unit_id' => $gram->id, 'quantity' => '50'],
            ],
            'steps' => [
                ['instruction' => 'Wymieszaj.'],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors([
            'tags.0',
            'tags.2',
        ], 'error.details');

        // Resolver handles pre-existing and repeated tag batches safely inside a transaction
        $resolver = app(RecipeTagResolver::class);
        $batch = [
            ['name' => 'Wegańskie', 'slug' => 'weganskie'],
            ['name' => 'Bez glutenu', 'slug' => 'bez-glutenu'],
        ];

        $firstIds = DB::transaction(fn (): array => $resolver->resolveIds($batch));
        $secondIds = DB::transaction(fn (): array => $resolver->resolveIds($batch));

        $this->assertSame($firstIds, $secondIds);
        $this->assertCount(2, $firstIds);
        $this->assertDatabaseCount('recipe_tags', 2);
    }

    public function test_cookbook_listing_supports_search_filters_sorting_and_pagination_for_owner_only(): void
    {
        $owner = $this->createApiUser();
        $otherUser = $this->createApiUser();
        $headers = $this->bearerHeaders($owner);

        $breakfast = RecipeCategory::query()->where('slug', 'sniadania')->firstOrFail();
        $dinner = RecipeCategory::query()->where('slug', 'obiady')->firstOrFail();
        $quickTag = RecipeTag::factory()->create(['name' => 'Szybkie', 'slug' => 'szybkie']);
        $fitTag = RecipeTag::factory()->create(['name' => 'Fit', 'slug' => 'fit']);

        $r1 = Recipe::factory()->for($owner)->create([
            'title' => 'Bananowa owsianka',
            'preparation_time_minutes' => 10,
            'category_id' => $breakfast->id,
            'visibility' => RecipeVisibility::Public,
        ]);
        $r1->tags()->attach([$quickTag->id, $fitTag->id]);

        $r2 = Recipe::factory()->for($owner)->create([
            'title' => 'Aromatyczne curry',
            'preparation_time_minutes' => 45,
            'category_id' => $dinner->id,
            'visibility' => RecipeVisibility::Private,
        ]);
        $r2->tags()->attach([$fitTag->id]);

        $r3 = Recipe::factory()->for($owner)->create([
            'title' => 'Ciepła zupa dyniowa',
            'preparation_time_minutes' => 30,
            'category_id' => $dinner->id,
            'visibility' => RecipeVisibility::Public,
        ]);

        // Another user's public recipe and a system recipe must never appear in owner's cookbook
        Recipe::factory()->for($otherUser)->public()->create(['title' => 'Cudzy przepis']);
        Recipe::factory()->system()->imported('52772')->create(['title' => 'Przepis systemowy']);

        // Default list returns only owner's 3 recipes
        $all = $this->withHeaders($headers)->getJson('/api/recipes?sort=title&direction=asc');
        $all->assertOk();
        $this->assertSame(3, $all->json('data.pagination.total'));
        $this->assertSame(
            ['Aromatyczne curry', 'Bananowa owsianka', 'Ciepła zupa dyniowa'],
            collect($all->json('data.items'))->pluck('title')->all()
        );

        // Search by tag name via `q`
        $byTagSearch = $this->withHeaders($headers)->getJson('/api/recipes?q=szybkie');
        $byTagSearch->assertOk();
        $this->assertSame([$r1->id], collect($byTagSearch->json('data.items'))->pluck('id')->all());

        // Filter by category, visibility and max_preparation_time
        $filtered = $this->withHeaders($headers)->getJson(
            "/api/recipes?category_id={$dinner->id}&visibility=public&max_preparation_time=30"
        );
        $filtered->assertOk();
        $this->assertSame([$r3->id], collect($filtered->json('data.items'))->pluck('id')->all());

        // Filter by exact tag slug + sort by preparation_time_minutes desc
        $byTagFilter = $this->withHeaders($headers)->getJson(
            '/api/recipes?tag=fit&sort=preparation_time_minutes&direction=desc'
        );
        $byTagFilter->assertOk();
        $this->assertSame([$r2->id, $r1->id], collect($byTagFilter->json('data.items'))->pluck('id')->all());

        // Pagination
        $page2 = $this->withHeaders($headers)->getJson('/api/recipes?sort=title&direction=asc&per_page=2&page=2');
        $page2->assertOk();
        $this->assertSame(2, $page2->json('data.pagination.page'));
        $this->assertSame(2, $page2->json('data.pagination.last_page'));
        $this->assertSame([$r3->id], collect($page2->json('data.items'))->pluck('id')->all());

        // Unknown query parameter -> 422
        $this->withHeaders($headers)->getJson('/api/recipes?hacker=1')->assertStatus(422);
    }
}
