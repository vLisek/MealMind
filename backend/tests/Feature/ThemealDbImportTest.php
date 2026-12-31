<?php

namespace Tests\Feature;

use App\Exceptions\TheMealDbException;
use App\Models\Ingredient;
use App\Models\IngredientSource;
use App\Models\Recipe;
use App\Models\RecipeCategory;
use App\Models\RecipeImage;
use App\Models\UnitAlias;
use App\Models\User;
use App\Services\Recipes\RecipeService;
use App\Services\ThemealDb\MealData;
use App\Services\ThemealDb\RecipeCopier;
use App\Services\ThemealDb\RecipeImageImporter;
use App\Services\ThemealDb\RecipeImporter;
use Database\Seeders\RecipeCategorySeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesTheMealDb;
use Tests\Concerns\InteractsWithRecipeApi;
use Tests\TestCase;

class ThemealDbImportTest extends TestCase
{
    use FakesTheMealDb;
    use InteractsWithRecipeApi;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Storage::fake('recipe_images');
        Sleep::fake();
        $this->seed([UnitSeeder::class, RecipeCategorySeeder::class]);
    }

    public function test_catalog_recipe_keeps_unknown_data_unknown(): void
    {
        $salt = Ingredient::factory()->create(['name' => 'Salt, table', 'normalized_name' => 'salt, table']);
        IngredientSource::factory()->create(['ingredient_id' => $salt->id, 'source' => 'usda_fdc', 'external_id' => '173468']);

        $result = $this->import($this->meal([], [['Salt', '1 tsp'], ['Mystery leaves', 'To taste'], ['Stock', null]]));
        $recipe = $result['recipe'];

        $this->assertSame('created', $result['outcome']);
        $this->assertSame(['system', null, 'themealdb', '52772', null, 'public'], [
            $recipe->owner_type->value, $recipe->user_id, $recipe->source->value,
            $recipe->external_id, $recipe->source_recipe_id, $recipe->visibility->value,
        ]);
        $this->assertNull($recipe->servings);
        $this->assertNull($recipe->preparation_time_minutes);
        $this->assertSame('obiady', $recipe->category->slug);
        $this->assertSame('Chicken', $recipe->source_metadata['category']);
        $this->assertCount(2, $recipe->tags);
        $this->assertSame(['Mix everything.', 'Bake.'], $recipe->steps->pluck('instruction')->all());

        [$first, $second, $third] = $recipe->ingredients->all();
        $this->assertSame([$salt->id, '1.000000', 'tsp', '5.000000'], [
            $first->ingredient_id, $first->quantity, $first->unit->code, $first->normalized_quantity,
        ]);
        $this->assertSame([null, null, null, 'Mystery leaves', 'To taste'], [
            $second->ingredient_id, $second->quantity, $second->unit_id,
            $second->source_ingredient_name, $second->source_quantity_text,
        ]);
        $this->assertNull($third->source_quantity_text);
        $this->assertSame(1, Ingredient::query()->count());
    }

    public function test_reseeding_an_older_unit_dictionary_enables_the_new_spoon_names(): void
    {
        UnitAlias::query()->whereIn('normalized_alias', ['tbs', 'tbls', 'tblsp'])->delete();
        // The documented deployment step.
        $this->artisan('db:seed', ['--class' => UnitSeeder::class, '--force' => true])->assertExitCode(0);

        $row = $this->import($this->meal([], [['Water', '2 tbs']]))['recipe']->ingredients->first();

        $this->assertSame(['tbsp', '30.000000'], [$row->unit->code, $row->normalized_quantity]);
    }

    public function test_other_category_is_a_main_dish_and_keeps_its_name(): void
    {
        $recipe = $this->import($this->meal(['strCategory' => 'Insects']))['recipe'];

        $this->assertSame('obiady', $recipe->category->slug);
        $this->assertSame('Insects', $recipe->source_metadata['category']);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function damagedIngredients(): array
    {
        return [
            'measure without a name' => [['strIngredient4' => '  ', 'strMeasure4' => '2 tsp']],
            'name that is not text' => [['strIngredient4' => ['Salt'], 'strMeasure4' => '']],
            'name that is too long' => [['strIngredient4' => str_repeat('a', 300), 'strMeasure4' => '']],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('damagedIngredients')]
    public function test_damaged_ingredient_rejects_the_whole_record(array $overrides): void
    {
        $this->expectException(TheMealDbException::class);

        MealData::fromArray($this->meal($overrides));
    }

    public function test_empty_slots_are_ignored(): void
    {
        $meal = $this->meal(['strIngredient4' => null, 'strMeasure4' => " \u{00A0} "]);

        $this->assertCount(3, MealData::fromArray($meal)->ingredients);
    }

    public function test_import_fills_an_empty_category_dictionary(): void
    {
        RecipeCategory::query()->delete();

        $this->assertSame('obiady', $this->import($this->meal())['recipe']->category->slug);
    }

    public function test_repeated_import_keeps_the_recipe_and_refresh_updates_only_the_catalog(): void
    {
        $recipe = $this->import($this->meal())['recipe'];
        $copy = app(RecipeCopier::class)->copy(User::factory()->create(), $recipe)['recipe'];

        $again = $this->import($this->meal(['strMeal' => 'Renamed']));
        $this->assertSame(['existing', $recipe->id, 'Teriyaki Test'], [$again['outcome'], $again['recipe']->id, $again['recipe']->title]);

        $refreshed = $this->import($this->meal(['strMeal' => 'Renamed'], [['Rice', '200g']]), refresh: true);
        $this->assertSame(['updated', $recipe->id, 'Renamed'], [$refreshed['outcome'], $refreshed['recipe']->id, $refreshed['recipe']->title]);
        $this->assertCount(1, $refreshed['recipe']->ingredients);
        $this->assertSame('Teriyaki Test', $copy->refresh()->title);
        $this->assertCount(3, $copy->ingredients()->get());
        $this->assertSame(2, Recipe::query()->count());
    }

    public function test_copies_are_private_independent_and_unique_per_user(): void
    {
        $this->fakeImage();
        $catalog = $this->import($this->meal())['recipe'];
        $this->assertTrue(app(RecipeImageImporter::class)->attach($catalog));

        [$anna, $marek] = User::factory()->count(2)->create()->all();
        $copier = app(RecipeCopier::class);

        $first = $copier->copy($anna, $catalog);
        $second = $copier->copy($marek, $catalog);
        $repeat = $copier->copy($anna, $catalog);

        $this->assertFalse($first['existed']);
        $this->assertTrue($repeat['existed']);
        $this->assertSame($first['recipe']->id, $repeat['recipe']->id);
        $this->assertNotSame($first['recipe']->id, $second['recipe']->id);

        $copy = $first['recipe'];
        $this->assertSame(['user', $anna->id, 'private', 'themealdb', '52772', $catalog->id], [
            $copy->owner_type->value, $copy->user_id, $copy->visibility->value,
            $copy->source->value, $copy->external_id, $copy->source_recipe_id,
        ]);
        $this->assertNotSame($catalog->image->path, $copy->image->path);
        $this->assertSame(RecipeImageImporter::ATTRIBUTION, $copy->image->attribution);
        $this->assertCount(3, Storage::disk('recipe_images')->allFiles());

        $recipes = app(RecipeService::class);
        $recipes->update($copy, ['title' => 'Mine', 'steps' => [['instruction' => 'Changed.']]]);

        $this->assertSame('Teriyaki Test', $catalog->refresh()->title);
        $this->assertSame('Teriyaki Test', $second['recipe']->refresh()->title);
        $this->assertCount(2, $catalog->steps()->get());

        // Removing the source leaves the copies and their files in place.
        $recipes->delete($catalog);

        $this->assertNull($copy->refresh()->source_recipe_id);
        Storage::disk('recipe_images')->assertExists($copy->image->path);
        $this->assertCount(2, Storage::disk('recipe_images')->allFiles());
        $this->assertSame($copy->id, $copier->findCopy($anna, 'themealdb', '52772')->id);
    }

    public function test_database_rejects_a_second_catalog_recipe_for_one_source_id(): void
    {
        $recipe = $this->import($this->meal())['recipe'];
        $duplicate = $recipe->replicate();

        $this->expectException(UniqueConstraintViolationException::class);

        $duplicate->save();
    }

    public function test_failed_copy_leaves_no_file_behind(): void
    {
        $this->fakeImage();
        $catalog = $this->import($this->meal())['recipe'];
        app(RecipeImageImporter::class)->attach($catalog);
        $user = User::factory()->create();

        RecipeImage::creating(fn () => throw new \RuntimeException('database down'));

        try {
            app(RecipeCopier::class)->copy($user, $catalog);
            $this->fail('Expected the copy to fail.');
        } catch (\RuntimeException) {
            $this->assertNull(app(RecipeCopier::class)->findCopy($user, 'themealdb', '52772'));
            $this->assertCount(1, Storage::disk('recipe_images')->allFiles());
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function forbiddenImageUrls(): array
    {
        return [
            'other host' => ['https://evil.example/images/media/meals/a.jpg'],
            'lookalike host' => ['https://www.themealdb.com.evil.example/images/media/meals/a.jpg'],
            'internal address' => ['https://169.254.169.254/images/media/meals/a.jpg'],
            'http' => ['http://www.themealdb.com/images/media/meals/a.jpg'],
            'port' => ['https://www.themealdb.com:8443/images/media/meals/a.jpg'],
            'credentials' => ['https://u:p@www.themealdb.com/images/media/meals/a.jpg'],
            'traversal' => ['https://www.themealdb.com/images/media/meals/../../a.jpg'],
            'query' => ['https://www.themealdb.com/images/media/meals/a.jpg?x=1'],
        ];
    }

    #[DataProvider('forbiddenImageUrls')]
    public function test_images_are_fetched_only_from_the_media_directory(string $url): void
    {
        $recipe = $this->import($this->meal(['strMealThumb' => $url]))['recipe'];

        $this->assertFalse(app(RecipeImageImporter::class)->attach($recipe));
        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function unusableImages(): array
    {
        return [
            'missing' => [404, ''],
            'redirect' => [302, ''],
            'not an image' => [200, '<?php echo 1;'],
            'too large' => [200, str_repeat('a', 5 * 1024 * 1024 + 1)],
        ];
    }

    #[DataProvider('unusableImages')]
    public function test_unusable_image_does_not_fail_the_recipe(int $status, string $body): void
    {
        Http::fake(['www.themealdb.com/images/*' => Http::response($body, $status)]);
        $recipe = $this->import($this->meal())['recipe'];

        $this->assertFalse(app(RecipeImageImporter::class)->attach($recipe));
        $this->assertSame([], Storage::disk('recipe_images')->allFiles());
        $this->assertTrue($recipe->exists());
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function lateDownloads(): array
    {
        return ['refresh with a newer picture' => [true], 'second plain attach' => [false]];
    }

    #[DataProvider('lateDownloads')]
    public function test_a_late_download_does_not_overwrite_a_newer_picture(bool $refresh): void
    {
        $bytes = $this->makeJpegFile(700, 700, 'meal.jpg')->getContent();
        $recipe = $this->import($this->meal())['recipe'];
        $newer = 'https://www.themealdb.com/images/media/meals/newer.jpg';
        $first = true;
        $stored = null;

        // While picture A is on its way, another writer stores picture B.
        Http::fake(function () use ($bytes, $recipe, $newer, $refresh, &$first, &$stored) {
            if ($first) {
                $first = false;
                $current = $recipe->fresh();

                if ($refresh) {
                    $current->source_metadata = ['image_url' => $newer] + $current->source_metadata;
                    $current->save();
                }

                app(RecipeImageImporter::class)->attach($current, $refresh);
                $stored = $current->image()->firstOrFail()->path;
            }

            return Http::response($bytes);
        });

        $this->assertTrue(app(RecipeImageImporter::class)->attach($recipe, $refresh));

        $this->assertSame($stored, $recipe->image()->firstOrFail()->path);
        $this->assertSame([$stored], Storage::disk('recipe_images')->allFiles());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function changedPictureSources(): array
    {
        return [
            'new picture url' => [['strMealThumb' => 'https://www.themealdb.com/images/media/meals/newer.jpg']],
            'new creative commons declaration' => [['strCreativeCommonsConfirmed' => 'Yes']],
        ];
    }

    /**
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('changedPictureSources')]
    public function test_a_copy_made_while_the_new_picture_downloads_never_carries_the_old_one(array $change): void
    {
        $bytes = $this->makeJpegFile(700, 700, 'meal.jpg')->getContent();
        $armed = false;
        $window = null;
        $copier = app(RecipeCopier::class);
        $images = app(RecipeImageImporter::class);
        [$anna, $marek] = User::factory()->count(2)->create()->all();

        // The refresh has committed when the download of picture B starts.
        Http::fake(function () use ($bytes, $copier, $marek, &$armed, &$window) {
            if ($armed) {
                $window ??= $copier->copy($marek, $this->import($this->meal())['recipe'])['recipe'];
            }

            return Http::response($bytes, 200, ['Content-Type' => 'image/jpeg']);
        });

        $catalog = $this->import($this->meal())['recipe'];
        $images->attach($catalog);
        $oldPath = $catalog->image()->firstOrFail()->path;
        $existing = $copier->copy($anna, $catalog)['recipe'];
        $existingPath = $existing->image()->firstOrFail()->path;

        $armed = true;
        $refreshed = $this->import($this->meal($change), refresh: true)['recipe'];
        $this->assertTrue($images->attach($refreshed, true));

        // The copy has the new metadata and no picture, never picture A.
        $this->assertNotNull($window);
        $this->assertEquals($refreshed->source_metadata, $window->source_metadata);
        $this->assertNull($window->image()->first());

        // The catalog got picture B and lost the file of A only after the commit.
        $current = $catalog->image()->firstOrFail();
        $this->assertSame($refreshed->source_metadata['image_url'], $current->source_url);
        $this->assertNotSame($oldPath, $current->path);
        Storage::disk('recipe_images')->assertMissing($oldPath);
        Storage::disk('recipe_images')->assertExists($current->path);

        // A copy made earlier keeps its own file.
        Storage::disk('recipe_images')->assertExists($existingPath);
        $this->assertSame($existingPath, $existing->image()->firstOrFail()->path);
    }

    public function test_a_refresh_with_the_same_picture_source_keeps_the_picture(): void
    {
        $this->fakeImage();
        $catalog = $this->import($this->meal())['recipe'];
        app(RecipeImageImporter::class)->attach($catalog);
        $path = $catalog->image()->firstOrFail()->path;

        $this->import($this->meal(['strMeal' => 'Renamed']), refresh: true);

        $this->assertSame($path, $catalog->image()->firstOrFail()->path);
        Storage::disk('recipe_images')->assertExists($path);
    }

    public function test_images_can_be_switched_off(): void
    {
        config(['services.themealdb.import_images' => false]);
        $recipe = $this->import($this->meal())['recipe'];

        $this->assertFalse(app(RecipeImageImporter::class)->attach($recipe));
        Http::assertNothingSent();
    }

    public function test_command_imports_once_and_reports(): void
    {
        config(['services.themealdb.import_images' => false]);
        Http::fake(['*' => Http::response(['meals' => [$this->meal(), $this->meal(['idMeal' => 'x'])]])]);

        $this->artisan('recipes:import-themealdb', ['--letter' => ['t']])
            ->expectsOutputToContain('Created: 1')
            ->expectsOutputToContain('Rejected: 1')
            ->assertExitCode(0);
        $this->artisan('recipes:import-themealdb', ['--letter' => ['t']])
            ->expectsOutputToContain('Unchanged: 1')
            ->assertExitCode(0);

        $this->assertSame(1, Recipe::query()->count());
    }

    public function test_command_dry_run_writes_nothing(): void
    {
        Http::fake(['*' => Http::response(['meals' => [$this->meal()]])]);

        $this->artisan('recipes:import-themealdb', ['--id' => ['52772'], '--dry-run' => true])
            ->expectsOutputToContain('New: 1')
            ->assertExitCode(0);

        $this->assertSame(0, Recipe::query()->count());
    }

    public function test_command_reports_upstream_failure_and_invalid_options(): void
    {
        Http::fake(['*' => Http::response('', 500)]);

        $this->artisan('recipes:import-themealdb', ['--id' => ['1']])->assertExitCode(1);
        Http::assertSentCount(3);

        foreach ([[], ['--limit' => '0'], ['--id' => ['abc']], ['--letter' => ['ab']], ['--id' => ['1'], '--all' => true]] as $options) {
            $this->artisan('recipes:import-themealdb', $options)->assertExitCode(2);
        }
    }

    /**
     * @param  array<string, mixed>  $meal
     * @return array{recipe: Recipe, outcome: string}
     */
    private function import(array $meal, bool $refresh = false): array
    {
        return app(RecipeImporter::class)->import(MealData::fromArray($meal), $refresh);
    }

    private function fakeImage(): void
    {
        $bytes = $this->makeJpegFile(700, 700, 'meal.jpg')->getContent();

        Http::fake(['www.themealdb.com/images/*' => Http::response($bytes, 200, ['Content-Type' => 'image/jpeg'])]);
    }
}
