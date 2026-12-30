<?php

namespace Tests\Feature;

use App\Enums\DietaryPropertyStatus;
use App\Enums\RecipeVisibility;
use App\Models\DietaryProperty;
use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\RecipeCategory;
use App\Models\RecipeIngredient;
use App\Models\RecipeStep;
use App\Models\RecipeTag;
use App\Models\Unit;
use App\Services\Ingredients\IngredientDietaryPropertyWriter;
use Database\Seeders\DietaryPropertySeeder;
use Database\Seeders\RecipeCategorySeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithRecipeApi;
use Tests\TestCase;

class PublicRecipeCatalogTest extends TestCase
{
    use InteractsWithRecipeApi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('recipe_images');
        $this->seed(UnitSeeder::class);
        $this->seed(RecipeCategorySeeder::class);
        $this->seed(DietaryPropertySeeder::class);
    }

    public function test_guests_and_authenticated_users_browse_only_public_recipes_without_exposing_owner_data(): void
    {
        $owner = $this->createApiUser();
        $viewer = $this->createApiUser();
        $admin = $this->createApiUser(admin: true);

        $publicUserRecipe = Recipe::factory()->for($owner)->public()->create([
            'title' => 'Publiczny rosół',
            'servings' => 4,
        ]);
        $systemRecipe = Recipe::factory()->system()->imported('52800')->create([
            'title' => 'Systemowe curry',
            'servings' => 2,
        ]);
        $privateRecipe = Recipe::factory()->for($owner)->private()->create([
            'title' => 'Tajna receptura rodzinna',
            'servings' => 2,
        ]);

        // Public listing as guest
        $guestList = $this->getJson('/api/recipes/public')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertSame(2, $guestList->json('data.pagination.total'));
        $ids = array_column($guestList->json('data.items'), 'id');
        $this->assertContains($publicUserRecipe->id, $ids);
        $this->assertContains($systemRecipe->id, $ids);
        $this->assertNotContains($privateRecipe->id, $ids);

        // No owner email or private user identifiers are exposed
        foreach ($guestList->json('data.items') as $item) {
            $this->assertArrayNotHasKey('user_id', $item);
            $this->assertArrayNotHasKey('user', $item);
            $this->assertArrayNotHasKey('email', $item);
        }

        // Same public catalog results for regular viewer, owner, and admin
        foreach ([$viewer, $owner, $admin] as $actor) {
            $response = $this->getJson('/api/recipes/public', $this->bearerHeaders($actor))
                ->assertOk();

            $this->assertSame(2, $response->json('data.pagination.total'));
            $this->assertNotContains($privateRecipe->id, array_column($response->json('data.items'), 'id'));
        }

        // Detail response: guest gets is_owner = false, owner gets is_owner = true, no owner email leaked
        $guestDetail = $this->getJson("/api/recipes/{$publicUserRecipe->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $publicUserRecipe->id)
            ->assertJsonPath('data.is_owner', false)
            ->assertJsonMissingPath('data.user_id')
            ->assertJsonMissingPath('data.user')
            ->assertJsonMissingPath('data.email');
        $this->assertStringNotContainsString($owner->email, (string) $guestDetail->getContent());

        $this->getJson("/api/recipes/{$publicUserRecipe->id}", $this->bearerHeaders($owner))
            ->assertOk()
            ->assertJsonPath('data.is_owner', true);

        $this->getJson("/api/recipes/{$publicUserRecipe->id}", $this->bearerHeaders($viewer))
            ->assertOk()
            ->assertJsonPath('data.is_owner', false);
    }

    public function test_public_tags_only_expose_tags_attached_to_public_recipes(): void
    {
        $owner = $this->createApiUser();
        $publicRecipe = Recipe::factory()->for($owner)->public()->create();
        $privateRecipe = Recipe::factory()->for($owner)->private()->create();

        $publicTag = RecipeTag::factory()->create(['name' => 'Wiosenne', 'slug' => 'wiosenne']);
        $sharedTag = RecipeTag::factory()->create(['name' => 'Szybkie', 'slug' => 'szybkie']);
        $privateOnlyTag = RecipeTag::factory()->create(['name' => 'Sekretne', 'slug' => 'sekretne']);
        $orphanTag = RecipeTag::factory()->create(['name' => 'Nieuzywane', 'slug' => 'nieuzywane']);

        $publicRecipe->tags()->attach([$publicTag->id, $sharedTag->id]);
        $privateRecipe->tags()->attach([$sharedTag->id, $privateOnlyTag->id]);

        $guestTags = $this->getJson('/api/recipes/public/tags')
            ->assertOk()
            ->json('data.items');

        $slugs = array_column($guestTags, 'slug');
        $this->assertSame(['szybkie', 'wiosenne'], $slugs);
        $this->assertNotContains($privateOnlyTag->slug, $slugs);
        $this->assertNotContains($orphanTag->slug, $slugs);

        // Search query on public tags still excludes private-only tags
        $this->getJson('/api/recipes/public/tags?q=sekret')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        $this->getJson('/api/recipes/public/tags?q=wios')
            ->assertOk()
            ->assertJsonPath('data.items.0.slug', 'wiosenne');

        // Protected cookbook tag dictionary remains intact for authenticated users
        $allCookbookTags = $this->getJson('/api/recipe-tags?q=sekret', $this->bearerHeaders($owner))
            ->assertOk()
            ->json('data.items');
        $this->assertSame(['sekretne'], array_column($allCookbookTags, 'slug'));
    }

    public function test_visibility_changes_immediately_propagate_across_catalog_tags_details_and_assets(): void
    {
        $owner = $this->createApiUser();
        $ownerHeaders = $this->bearerHeaders($owner);
        $viewerHeaders = $this->bearerHeaders($this->createApiUser());

        $recipe = Recipe::factory()->for($owner)->public()->create([
            'title' => 'Zupa dyniowa',
            'servings' => 2,
        ]);
        $tag = RecipeTag::factory()->create(['name' => 'Jesienne', 'slug' => 'jesienne']);
        $recipe->tags()->attach($tag->id);

        $this->post("/api/recipes/{$recipe->id}/image", [
            'image' => $this->makePngFile(400, 300),
        ], $ownerHeaders)->assertOk();

        // Visible publicly before switch (`/dietary-classification` REPEATABLE READ is verified in RecipeDietaryApiTest)
        $this->getJson('/api/recipes/public?q=dyniowa')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);
        $this->getJson('/api/recipes/public/tags?q=jesien')
            ->assertOk()
            ->assertJsonCount(1, 'data.items');
        $this->getJson("/api/recipes/{$recipe->id}")->assertOk();
        $this->getJson("/api/recipes/{$recipe->id}/scaled?servings=4")->assertOk();
        $this->getJson("/api/recipes/{$recipe->id}/nutrition?servings=4")->assertOk();
        $this->get("/api/recipes/{$recipe->id}/image")->assertOk();

        // Switch visibility to private via cookbook PATCH
        $this->patchJson("/api/recipes/{$recipe->id}", ['visibility' => RecipeVisibility::Private->value], $ownerHeaders)
            ->assertOk();

        // Disappears from public catalog, public tags, and all shared read endpoints for guests and other users
        $this->getJson('/api/recipes/public?q=dyniowa')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 0);
        $this->getJson('/api/recipes/public/tags?q=jesien')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        foreach ([[], $viewerHeaders] as $headers) {
            $this->getJson("/api/recipes/{$recipe->id}", $headers)->assertNotFound();
            $this->getJson("/api/recipes/{$recipe->id}/scaled?servings=4", $headers)->assertNotFound();
            $this->getJson("/api/recipes/{$recipe->id}/nutrition?servings=4", $headers)->assertNotFound();
            $this->get("/api/recipes/{$recipe->id}/image", $headers)->assertNotFound();
        }

        // Owner still has full access to their private recipe
        $this->getJson("/api/recipes/{$recipe->id}", $ownerHeaders)->assertOk();
        $this->get("/api/recipes/{$recipe->id}/image", $ownerHeaders)->assertOk();

        // Switch back to public — immediately visible again
        $this->patchJson("/api/recipes/{$recipe->id}", ['visibility' => RecipeVisibility::Public->value], $ownerHeaders)
            ->assertOk();

        $this->getJson('/api/recipes/public?q=dyniowa')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);
        $this->getJson("/api/recipes/{$recipe->id}")->assertOk();
    }

    public function test_public_catalog_supports_combined_sfwp_and_deterministic_sorting(): void
    {
        $owner = $this->createApiUser();
        $breakfast = RecipeCategory::query()->where('slug', 'sniadania')->firstOrFail();
        $dinner = RecipeCategory::query()->where('slug', 'obiady')->firstOrFail();
        $gram = Unit::query()->where('code', 'g')->firstOrFail();

        $quickTag = RecipeTag::factory()->create(['name' => 'Szybkie', 'slug' => 'szybkie']);
        $sweetTag = RecipeTag::factory()->create(['name' => 'Na słodko', 'slug' => 'na-slodko']);

        $veganProp = DietaryProperty::query()->where('type', 'diet')->where('code', 'vegan')->firstOrFail();
        $oats = Ingredient::factory()->create(['name' => 'Płatki owsiane']);
        $egg = Ingredient::factory()->create(['name' => 'Jajko']);
        $writer = app(IngredientDietaryPropertyWriter::class);
        $writer->write($oats->id, $veganProp->id, DietaryPropertyStatus::Present, 'review:test');
        $writer->write($egg->id, $veganProp->id, DietaryPropertyStatus::Absent, 'review:test');

        $fixedTime = now()->subDay()->startOfSecond();

        $r1 = Recipe::factory()->for($owner)->public()->create([
            'title' => 'Bananowa owsianka',
            'category_id' => $breakfast->id,
            'preparation_time_minutes' => 15,
            'created_at' => $fixedTime,
        ]);
        $r1->tags()->attach([$quickTag->id, $sweetTag->id]);
        RecipeIngredient::factory()->for($r1)->for($oats)->for($gram)->create(['quantity' => '80', 'position' => 1]);

        $r2 = Recipe::factory()->for($owner)->public()->create([
            'title' => 'Ananasowa owsianka',
            'category_id' => $breakfast->id,
            'preparation_time_minutes' => 15,
            'created_at' => $fixedTime,
        ]);
        $r2->tags()->attach([$quickTag->id]);
        RecipeIngredient::factory()->for($r2)->for($oats)->for($gram)->create(['quantity' => '60', 'position' => 1]);

        $r3 = Recipe::factory()->for($owner)->public()->create([
            'title' => 'Jajecznica szybka',
            'category_id' => $breakfast->id,
            'preparation_time_minutes' => 10,
            'created_at' => $fixedTime->copy()->addHour(),
        ]);
        $r3->tags()->attach([$quickTag->id]);
        RecipeIngredient::factory()->for($r3)->for($egg)->for($gram)->create(['quantity' => '120', 'position' => 1]);

        $r4 = Recipe::factory()->for($owner)->public()->create([
            'title' => 'Obiad bez czasu',
            'category_id' => $dinner->id,
            'preparation_time_minutes' => null,
            'created_at' => $fixedTime->copy()->addHours(2),
        ]);
        RecipeIngredient::factory()->for($r4)->for($oats)->for($gram)->create(['quantity' => '100', 'position' => 1]);

        // Private recipe matching every filter must never leak into results or total count
        $privateMatch = Recipe::factory()->for($owner)->private()->create([
            'title' => 'Prywatna owsianka',
            'category_id' => $breakfast->id,
            'preparation_time_minutes' => 5,
            'created_at' => $fixedTime,
        ]);
        $privateMatch->tags()->attach([$quickTag->id]);
        RecipeIngredient::factory()->for($privateMatch)->for($oats)->for($gram)->create(['quantity' => '50', 'position' => 1]);

        // Combined filters: q + category_id + tag + max_preparation_time + diet + sort + pagination
        $combined = $this->getJson(
            "/api/recipes/public?q=owsianka&category_id={$breakfast->id}&tag=szybkie&max_preparation_time=15&diet=vegan&sort=title&direction=asc&per_page=1&page=1",
        )->assertOk();

        $this->assertSame(2, $combined->json('data.pagination.total'));
        $this->assertSame(2, $combined->json('data.pagination.last_page'));
        $this->assertSame($r2->id, $combined->json('data.items.0.id'));

        $page2 = $this->getJson(
            "/api/recipes/public?q=owsianka&category_id={$breakfast->id}&tag=szybkie&max_preparation_time=15&diet=vegan&sort=title&direction=asc&per_page=1&page=2",
        )->assertOk();
        $this->assertSame($r1->id, $page2->json('data.items.0.id'));

        // Search by tag word ("słodko")
        $byTagWord = $this->getJson('/api/recipes/public?q=slodko')->assertOk();
        $this->assertSame([$r1->id], array_column($byTagWord->json('data.items'), 'id'));

        // Deterministic sort by preparation_time_minutes asc (ties broken by id asc, NULLS LAST)
        $byPrepTime = $this->getJson('/api/recipes/public?sort=preparation_time_minutes&direction=asc')->assertOk();
        $this->assertSame([$r3->id, $r1->id, $r2->id, $r4->id], array_column($byPrepTime->json('data.items'), 'id'));

        // Deterministic sort by created_at desc (ties between r1 and r2 broken by id desc)
        $byCreatedDesc = $this->getJson('/api/recipes/public?sort=created_at&direction=desc')->assertOk();
        $this->assertSame([$r4->id, $r3->id, $r2->id, $r1->id], array_column($byCreatedDesc->json('data.items'), 'id'));
    }

    public function test_public_catalog_rejects_invalid_query_parameters_with_422(): void
    {
        $invalidQueries = [
            'visibility=private',
            'visibility=public',
            'diet=omnivore',
            'diet=flexitarian',
            'diet=keto',
            'sort=updated_at',
            'sort=rating',
            'direction=up',
            'max_preparation_time=-1',
            'max_preparation_time=10081',
            'category_id=0',
            'page=0',
            'per_page=0',
            'per_page=51',
            'unknown=1',
        ];

        foreach ($invalidQueries as $query) {
            $this->getJson("/api/recipes/public?{$query}")
                ->assertUnprocessable()
                ->assertJsonPath('error.code', 'validation_failed');
        }

        $this->getJson('/api/recipes/public/tags?limit=0')->assertUnprocessable();
        $this->getJson('/api/recipes/public/tags?limit=51')->assertUnprocessable();
        $this->getJson('/api/recipes/public/tags?extra=1')->assertUnprocessable();
    }

    public function test_public_catalog_and_details_avoid_n_plus_one_queries(): void
    {
        $owner = $this->createApiUser();
        $gram = Unit::query()->where('code', 'g')->firstOrFail();
        $ingredient = Ingredient::factory()->create();
        $tag = RecipeTag::factory()->create();

        for ($i = 0; $i < 6; $i++) {
            $recipe = Recipe::factory()->for($owner)->public()->create();
            $recipe->tags()->attach($tag->id);
            RecipeIngredient::factory()->for($recipe)->for($ingredient)->for($gram)->create(['position' => 1]);
            RecipeStep::factory()->for($recipe)->create(['position' => 1]);
        }

        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/recipes/public')->assertOk()->assertJsonCount(6, 'data.items');
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Count query + recipes + category + tags + image = 5 queries (well below linear growth)
        $this->assertLessThanOrEqual(8, $queryCount);
    }

    public function test_guest_can_integrate_scaling_and_nutrition_while_compatibility_requires_jwt(): void
    {
        $owner = $this->createApiUser();
        $gram = Unit::query()->where('code', 'g')->firstOrFail();

        $oats = Ingredient::factory()->withNutrition([
            'energy_kcal' => '400.0000',
            'protein_g' => '12.0000',
            'carbohydrates_g' => '68.0000',
            'fat_g' => '8.0000',
        ])->create(['name' => 'Płatki owsiane']);

        $recipe = Recipe::factory()->for($owner)->public()->create(['servings' => 2]);
        RecipeIngredient::factory()->for($recipe)->for($oats)->for($gram)->create([
            'quantity' => '100.000000',
            'position' => 1,
        ]);

        // Guest scales to 4 servings and reads synchronized nutrition
        $this->getJson("/api/recipes/{$recipe->id}/scaled?servings=4")
            ->assertOk()
            ->assertJsonPath('data.ingredients.0.scaled_quantity', '200.000000');

        $this->getJson("/api/recipes/{$recipe->id}/nutrition?servings=4")
            ->assertOk()
            ->assertJsonPath('data.status', 'complete')
            ->assertJsonPath('data.total.energy_kcal.value', '400.0000')
            ->assertJsonPath('data.per_serving.energy_kcal.value', '200.0000')
            ->assertJsonPath('data.for_target_servings.energy_kcal.value', '800.0000');

        // Personalized compatibility remains strictly JWT-only
        $this->getJson("/api/recipes/{$recipe->id}/compatibility")->assertUnauthorized();
    }
}
