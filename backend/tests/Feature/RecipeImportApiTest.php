<?php

namespace Tests\Feature;

use App\Exceptions\TheMealDbException;
use App\Jobs\ImportThemealdbRecipe;
use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\TaskRun;
use App\Models\Unit;
use App\Models\UnitAlias;
use App\Models\User;
use App\Services\ThemealDb\MealData;
use App\Services\ThemealDb\RecipeImporter;
use Database\Seeders\RecipeCategorySeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\FakesTheMealDb;
use Tests\Concerns\InteractsWithRecipeApi;
use Tests\TestCase;

class RecipeImportApiTest extends TestCase
{
    use FakesTheMealDb;
    use InteractsWithRecipeApi;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Storage::fake('recipe_images');
        config(['services.themealdb.import_images' => false]);
        $this->seed([UnitSeeder::class, RecipeCategorySeeder::class]);
    }

    public function test_guests_cannot_search_or_import(): void
    {
        $this->getJson('/api/themealdb/meals?q=pie')->assertUnauthorized();
        $this->postJson('/api/recipe-imports', ['external_id' => '52772'])->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_search_returns_local_ids_of_the_caller_only(): void
    {
        [$user, $other] = [$this->createApiUser(), $this->createApiUser()];
        Http::fake(['*' => Http::response(['meals' => [$this->meal()]])]);
        $catalog = app(RecipeImporter::class)->import(MealData::fromArray($this->meal()))['recipe'];
        $this->requestImport($other)->assertStatus(202);

        $response = $this->withHeaders($this->bearerHeaders($user))->getJson('/api/themealdb/meals?q=Teriyaki');

        $response->assertOk()->assertExactJson(['data' => ['items' => [[
            'external_id' => '52772',
            'title' => 'Teriyaki Test',
            'category' => 'Chicken',
            'area' => 'Japanese',
            'catalog_recipe_id' => $catalog->id,
            'my_recipe_id' => null,
        ]]]]);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        // The second identical search is served from the cache.
        $this->withHeaders($this->bearerHeaders($user))->getJson('/api/themealdb/meals?q=teriyaki')->assertOk();
        Http::assertSentCount(1);
    }

    public function test_search_validation_and_upstream_errors(): void
    {
        $headers = $this->bearerHeaders($this->createApiUser());

        foreach (['', '?q=a', '?q='.str_repeat('a', 101), '?q=pie&page=2', '?q[]=pie'] as $query) {
            $this->withHeaders($headers)->getJson('/api/themealdb/meals'.$query)
                ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        }

        Http::fake(['*' => Http::sequence()
            ->push('boom', 500)
            ->pushResponse(fn () => throw new ConnectionException('secret url'))]);

        $this->withHeaders($headers)->getJson('/api/themealdb/meals?q=one')
            ->assertStatus(502)->assertJsonPath('error.code', 'upstream_error');
        $this->withHeaders($headers)->getJson('/api/themealdb/meals?q=two')
            ->assertStatus(503)->assertExactJson(['error' => [
                'code' => 'upstream_unavailable',
                'message' => 'TheMealDB is unavailable.',
            ]]);
    }

    public function test_import_creates_catalog_and_private_copy_then_returns_it(): void
    {
        $user = $this->createApiUser();
        Http::fake(['*' => Http::response(['meals' => [$this->meal()]])]);

        $taskId = $this->requestImport($user)->assertStatus(202)->json('data.id');

        $task = $this->withHeaders($this->bearerHeaders($user))->getJson("/api/tasks/{$taskId}")
            ->assertOk()->assertJsonPath('data.status', 'succeeded')
            ->assertJsonPath('data.result.already_exists', false);
        $copy = Recipe::query()->findOrFail($task->json('data.result.recipe_id'));
        $this->assertSame([$user->id, 'private'], [$copy->user_id, $copy->visibility->value]);
        $this->assertSame(2, Recipe::query()->count());

        $this->requestImport($user)->assertOk()
            ->assertExactJson(['data' => ['recipe_id' => $copy->id, 'already_exists' => true]]);
        Http::assertSentCount(1);

        // Another user copies the stored catalog recipe without any request.
        $this->requestImport($this->createApiUser())->assertStatus(202);
        Http::assertSentCount(1);
        $this->assertSame(3, Recipe::query()->count());
    }

    public function test_repeated_requests_share_one_run_and_redelivery_changes_nothing(): void
    {
        Queue::fake();
        $user = $this->createApiUser();

        $first = $this->requestImport($user)->assertStatus(202)->json('data.id');
        $second = $this->requestImport($user)->assertStatus(202)->json('data.id');

        $this->assertSame($first, $second);
        Queue::assertPushed(ImportThemealdbRecipe::class, 1);

        Http::fake(['*' => Http::response(['meals' => [$this->meal()]])]);
        app()->call([new ImportThemealdbRecipe($first), 'handle']);
        app()->call([new ImportThemealdbRecipe($first), 'handle']);

        $this->assertSame(TaskRun::STATUS_SUCCEEDED, TaskRun::findOrFail($first)->status);
        $this->assertSame(2, Recipe::query()->count());
    }

    public function test_unknown_recipe_and_upstream_failure_mark_the_task(): void
    {
        Queue::fake();
        $user = $this->createApiUser();
        Http::fake(['*' => Http::sequence()->push(['meals' => null])->push('boom', 500)]);

        $missing = $this->requestImport($user, '1')->json('data.id');
        $job = (new ImportThemealdbRecipe($missing))->withFakeQueueInteractions();
        app()->call([$job, 'handle']);
        $job->assertFailed();
        // The fake queue job records the failure but does not call failed().
        $job->failed(new TheMealDbException('No recipe.', 'not_found'));
        $this->assertSame(['failed', 'not_found'], [TaskRun::find($missing)->status, TaskRun::find($missing)->error_code]);

        // A transient error is rethrown for the queue to retry.
        $transient = $this->requestImport($user, '2')->json('data.id');
        try {
            app()->call([new ImportThemealdbRecipe($transient), 'handle']);
            $this->fail('Expected a retryable failure.');
        } catch (TheMealDbException $e) {
            $this->assertTrue($e->retryable);
            $this->assertSame('running', TaskRun::find($transient)->status);
        }

        (new ImportThemealdbRecipe($transient))->failed(new \RuntimeException('SQL with secrets'));
        $this->assertSame(['internal_error', 'The import failed unexpectedly.'], [
            TaskRun::find($transient)->error_code, TaskRun::find($transient)->error_message,
        ]);
        $this->assertSame(0, Recipe::query()->count());
    }

    public function test_task_succeeds_with_a_reseeded_dictionary_and_the_new_spoon_name(): void
    {
        UnitAlias::query()->whereIn('normalized_alias', ['tbs', 'tbls', 'tblsp'])->delete();
        $this->artisan('db:seed', ['--class' => UnitSeeder::class, '--force' => true])->assertExitCode(0);
        Http::fake(['*' => Http::response(['meals' => [$this->meal([], [['Water', '2 tbs']])]])]);
        $user = $this->createApiUser();

        $taskId = $this->requestImport($user)->json('data.id');

        $this->assertSame(TaskRun::STATUS_SUCCEEDED, TaskRun::findOrFail($taskId)->status);
        $row = Recipe::query()->where('user_id', $user->id)->firstOrFail()->ingredients()->firstOrFail();
        $this->assertSame(['tbsp', '30.000000'], [$row->unit->code, $row->normalized_quantity]);
    }

    public function test_another_recipe_in_the_lookup_answer_writes_nothing(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response(['meals' => [$this->meal(['idMeal' => '999'])]])]);
        $taskId = $this->requestImport($this->createApiUser())->json('data.id');
        $job = (new ImportThemealdbRecipe($taskId))->withFakeQueueInteractions();

        app()->call([$job, 'handle']);

        $job->assertFailed();
        $this->assertSame(0, Recipe::query()->count());
    }

    public function test_tasks_of_another_user_are_not_disclosed(): void
    {
        Queue::fake();
        $taskId = $this->requestImport($this->createApiUser())->json('data.id');

        $this->withHeaders($this->bearerHeaders($this->createApiUser()))
            ->getJson("/api/tasks/{$taskId}")->assertNotFound();
    }

    public function test_import_accepts_only_a_source_id(): void
    {
        Queue::fake();
        $headers = $this->bearerHeaders($this->createApiUser());

        foreach ([
            [], ['external_id' => ''], ['external_id' => 52772], ['external_id' => '0'], ['external_id' => '1; DROP'],
            ['external_id' => '1', 'user_id' => 5], ['external_id' => '1', 'image_url' => 'http://x'],
        ] as $body) {
            $this->withHeaders($headers)->postJson('/api/recipe-imports', $body)->assertStatus(422);
        }

        $this->call('POST', '/api/recipe-imports', server: $this->transformHeadersToServerVars($headers + ['Content-Type' => 'text/plain']), content: '{"external_id":"1"}')
            ->assertStatus(422);
        Queue::assertNothingPushed();
    }

    public function test_import_requests_are_rate_limited_per_user(): void
    {
        Queue::fake();
        $user = $this->createApiUser();

        // One login: signing in again for every request has its own limit.
        $headers = $this->bearerHeaders($user);

        for ($i = 1; $i <= 10; $i++) {
            $this->withHeaders($headers)->postJson('/api/recipe-imports', ['external_id' => (string) $i])->assertStatus(202);
        }

        $this->withHeaders($headers)->postJson('/api/recipe-imports', ['external_id' => '11'])
            ->assertStatus(429)->assertHeader('Retry-After');
        $this->requestImport($this->createApiUser(), '11')->assertStatus(202);
    }

    public function test_detail_shows_provenance_and_missing_data_that_completing_removes(): void
    {
        $user = $this->createApiUser();
        $product = Ingredient::factory()->create();
        Http::fake(['*' => Http::response(['meals' => [$this->meal([], [['Salt', 'To taste']])]])]);
        $this->requestImport($user)->assertStatus(202);
        $copy = Recipe::query()->where('user_id', $user->id)->firstOrFail();
        $row = $copy->ingredients()->firstOrFail();
        $headers = $this->bearerHeaders($user);

        $this->withHeaders($headers)->getJson("/api/recipes/{$copy->id}")->assertOk()
            ->assertJsonPath('data.provenance.url', 'https://www.themealdb.com/meal/52772')
            ->assertJsonPath('data.provenance.category', 'Chicken')
            ->assertJsonPath('data.provenance.meal_role', 'main')
            ->assertJsonPath('data.provenance.image', null)
            ->assertJsonPath('data.missing', [
                'servings' => true, 'preparation_time' => true,
                'ingredient_ids' => [$row->id], 'quantity_ids' => [$row->id], 'unit_ids' => [$row->id],
            ]);

        $unit = Unit::query()->where('code', 'g')->value('id');
        $patched = $this->withHeaders($headers)->patchJson("/api/recipes/{$copy->id}", [
            'servings' => 4,
            'ingredients' => [[
                'id' => $row->id, 'ingredient_id' => $product->id, 'unit_id' => $unit, 'quantity' => '5',
                'source_ingredient_name' => 'Salt', 'source_quantity_text' => 'To taste',
            ]],
        ])->assertOk();

        $newRowId = $patched->json('data.ingredients.0.id');
        $patched->assertJsonPath('data.missing.servings', false)
            ->assertJsonPath('data.missing.ingredient_ids', [])
            ->assertJsonPath('data.missing.quantity_ids', [])
            ->assertJsonPath('data.ingredients.0.source_ingredient_name', 'Salt')
            ->assertJsonPath('data.ingredients.0.source_quantity_text', 'To taste');
        $this->assertNotNull($newRowId);

        $this->withHeaders($headers)->getJson("/api/recipes/{$copy->id}/nutrition")->assertOk()
            ->assertJsonPath('data.base_servings', 4);
    }

    public function test_imported_recipes_work_with_catalog_nutrition_and_classification(): void
    {
        config(['services.themealdb.import_images' => false]);
        $catalog = app(RecipeImporter::class)->import(MealData::fromArray($this->meal()))['recipe'];

        $this->getJson('/api/recipes/public')->assertOk()->assertJsonPath('data.items.0.source', 'themealdb');
        $this->getJson("/api/recipes/{$catalog->id}")->assertOk()->assertJsonPath('data.provenance.name', 'TheMealDB');
        $this->getJson("/api/recipes/{$catalog->id}/nutrition")->assertOk()->assertJsonPath('data.status', 'unavailable');
        $this->getJson('/api/recipes/public?diet=vegan')->assertOk()->assertJsonPath('data.items', []);

        $headers = $this->bearerHeaders(User::factory()->create(['password' => self::TEST_PASSWORD]));
        $this->withHeaders($headers)->patchJson("/api/recipes/{$catalog->id}", ['title' => 'Mine'])->assertForbidden();
        $this->withHeaders($headers)->deleteJson("/api/recipes/{$catalog->id}")->assertForbidden();
    }

    private function requestImport(User $user, string $externalId = '52772'): TestResponse
    {
        return $this->withHeaders($this->bearerHeaders($user))
            ->postJson('/api/recipe-imports', ['external_id' => $externalId]);
    }
}
