<?php

namespace Tests\Feature;

use App\Enums\NutritionStatus;
use App\Models\Ingredient;
use App\Models\IngredientNutrition;
use App\Models\IngredientSource;
use App\Models\User;
use App\Services\Ingredients\IngredientNameNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AuthenticatesWithJwt;
use Tests\TestCase;

class IngredientReadApiTest extends TestCase
{
    use AuthenticatesWithJwt;
    use RefreshDatabase;

    private User $user;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->configureJwt();

        $this->user = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
    }

    public function test_guests_get_401_even_for_unknown_ids(): void
    {
        $id = $this->ingredient('Salt')->id;

        foreach ([
            '/api/ingredients',
            "/api/ingredients/{$id}",
            '/api/ingredients/999999',
            '/api/admin/ingredients',
            "/api/admin/ingredients/{$id}",
            '/api/admin/ingredients/999999',
        ] as $url) {
            $this->getJson($url)->assertStatus(401);
        }
    }

    public function test_regular_users_cannot_use_admin_endpoints(): void
    {
        $id = $this->ingredient('Salt')->id;

        $this->get_as($this->user, "/api/admin/ingredients/{$id}")
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'forbidden');
        $this->get_as($this->user, '/api/admin/ingredients')->assertStatus(403);
        // Authorization comes before validation of the parameters.
        $this->get_as($this->user, '/api/admin/ingredients?per_page=1000&nope=1')->assertStatus(403);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unknownIds(): array
    {
        return [
            'missing' => ['999999'],
            'text' => ['abc'],
            'zero' => ['0'],
            'beyond bigint' => ['99999999999999999999'],
        ];
    }

    #[DataProvider('unknownIds')]
    public function test_unknown_ids_are_404(string $id): void
    {
        $this->get_as($this->user, "/api/ingredients/{$id}")
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'not_found');
        $this->get_as($this->admin, "/api/admin/ingredients/{$id}")->assertStatus(404);
    }

    public function test_user_list_has_only_active_products_but_inactive_one_is_readable_by_id(): void
    {
        $active = $this->ingredient('Active');
        $inactive = $this->ingredient('Hidden', active: false);

        $this->assertSame([$active->id], $this->ids($this->get_as($this->user, '/api/ingredients')));
        $this->get_as($this->user, "/api/ingredients/{$inactive->id}")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
        $this->assertSame(
            [$active->id, $inactive->id],
            $this->ids($this->get_as($this->admin, '/api/admin/ingredients')),
        );
        $this->assertSame(
            [$inactive->id],
            $this->ids($this->get_as($this->admin, '/api/admin/ingredients?is_active=false')),
        );
    }

    public function test_item_representation_keeps_decimals_as_strings_and_missing_data_as_null(): void
    {
        $empty = $this->ingredient('A empty');
        $zero = $this->ingredient('B zero', nutrition: ['energy_kcal' => '0', 'protein_g' => '12.5']);
        $zero->aliases()->create(['name' => 'Zero PL', 'normalized_name' => 'zero pl', 'locale' => 'pl']);

        $response = $this->get_as($this->user, '/api/ingredients')->assertOk();

        $response->assertJsonPath('data.items.0.id', $empty->id)
            ->assertJsonPath('data.items.0.nutrition', null)
            ->assertJsonPath('data.items.0.nutrition_source', null)
            ->assertJsonPath('data.items.0.nutrition_status', 'missing')
            ->assertJsonPath('data.items.0.origin', 'manual')
            ->assertJsonPath('data.items.0.aliases', []);
        $this->assertSame(
            [
                'energy_kcal' => '0.0000',
                'protein_g' => '12.5000',
                'carbohydrates_g' => null,
                'fat_g' => null,
            ],
            $response->json('data.items.1.nutrition'),
        );
        $response->assertJsonPath('data.items.1.nutrition_status', 'partial')
            ->assertJsonPath('data.items.1.aliases', [['name' => 'Zero PL', 'locale' => 'pl']])
            ->assertJsonMissingPath('data.items.1.description')
            ->assertJsonMissingPath('data.items.1.normalized_name')
            ->assertJsonMissingPath('data.items.1.sources');
    }

    public function test_detail_shows_source_metadata_to_administrators_only(): void
    {
        $ingredient = $this->ingredient('Butter');
        $ingredient->update(['density_g_per_ml' => '0.911', 'description' => 'Opis']);
        $source = IngredientSource::factory()->create([
            'ingredient_id' => $ingredient->id,
            'external_id' => '12345',
            'source_name' => 'Butter, salted',
        ]);
        IngredientNutrition::factory()->fromSource($source)->create();

        $this->get_as($this->user, "/api/ingredients/{$ingredient->id}")
            ->assertOk()
            ->assertJsonPath('data.description', 'Opis')
            ->assertJsonPath('data.density_g_per_ml', '0.911000')
            ->assertJsonPath('data.origin', 'usda_fdc')
            ->assertJsonPath('data.nutrition_source', 'usda_fdc')
            ->assertJsonMissingPath('data.sources');

        $this->get_as($this->admin, "/api/admin/ingredients/{$ingredient->id}")
            ->assertOk()
            ->assertJsonPath('data.sources.0.external_id', '12345')
            ->assertJsonPath('data.sources.0.source_name', 'Butter, salted')
            ->assertJsonMissingPath('data.sources.0.id');
    }

    public function test_origin_filter_is_independent_of_the_nutrition_source(): void
    {
        $manual = $this->ingredient('A manual');
        $edited = $this->ingredient('B imported, edited', nutrition: ['energy_kcal' => '1']);
        IngredientSource::factory()->create(['ingredient_id' => $edited->id]);

        $response = $this->get_as($this->admin, '/api/admin/ingredients?source=usda_fdc');
        $this->assertSame([$edited->id], $this->ids($response));
        $response->assertJsonPath('data.items.0.origin', 'usda_fdc')
            ->assertJsonPath('data.items.0.nutrition_source', 'manual');

        $this->assertSame(
            [$manual->id],
            $this->ids($this->get_as($this->admin, '/api/admin/ingredients?source=manual')),
        );
    }

    public function test_a_product_with_several_sources_keeps_the_first_one_as_origin(): void
    {
        $id = $this->ingredient('Butter', nutrition: ['fat_g' => '1'])->id;
        IngredientSource::factory()->create(['ingredient_id' => $id, 'source' => 'other_source']);
        IngredientSource::factory()->create(['ingredient_id' => $id, 'source' => 'usda_fdc']);

        $response = $this->get_as($this->admin, '/api/admin/ingredients?source=usda_fdc');
        $this->assertSame([$id], $this->ids($response));
        $response->assertJsonPath('data.items.0.origin', 'other_source')
            ->assertJsonPath('data.items.0.nutrition_source', 'manual');

        $this->assertSame([], $this->ids($this->get_as($this->admin, '/api/admin/ingredients?source=manual')));

        $this->get_as($this->admin, "/api/admin/ingredients/{$id}")
            ->assertOk()
            ->assertJsonPath('data.origin', 'other_source')
            ->assertJsonPath('data.sources.0.source', 'other_source')
            ->assertJsonPath('data.sources.1.source', 'usda_fdc');
    }

    public function test_search_matches_all_words_within_one_name_without_duplicates(): void
    {
        $milk = $this->ingredient('Milk, whole', aliases: ['Mleko pełne', 'Mleko tłuste pełne']);
        $skim = $this->ingredient('Milk, skim', aliases: ['Mleko chude']);
        // The words are spread over two aliases, which must not count as a match.
        $this->ingredient('Cream', aliases: ['Mleko kozie', 'Pełne ziarno']);

        $search = fn (string $q): array => $this->ids(
            $this->get_as($this->user, '/api/ingredients?q='.urlencode($q))
        );

        $this->assertSame([$milk->id], $search('whole MILK'));
        $this->assertSame([$milk->id], $search('mleko pelne'));
        $this->assertSame([$milk->id], $search('pełne'.' mleko'));
        $this->assertSame([$skim->id, $milk->id], $search('milk'));
        $this->assertSame([], $search('mleko whole'));
        // Nothing searchable left is the same as an empty `q`, whether or not the
        // framework trims the character (zero-width space) or not (NUL).
        $this->assertCount(3, $search("\u{200B}"));
        $this->assertCount(3, $search("\x07"));
    }

    public function test_wildcards_and_backslashes_are_searched_as_text(): void
    {
        $percent = $this->ingredient('Cream 30%');
        $underscore = $this->ingredient('Code a_b');
        $backslash = $this->ingredient('Path c\\d');
        $this->ingredient('Cream 300 axb');

        foreach (['%' => $percent, '_' => $underscore, '\\' => $backslash, '30%' => $percent, 'a_b' => $underscore] as $q => $expected) {
            $this->assertSame(
                [$expected->id],
                $this->ids($this->get_as($this->user, '/api/ingredients?q='.urlencode((string) $q))),
                "Query: {$q}",
            );
        }
    }

    public function test_nutrition_status_filter_agrees_with_the_derived_status(): void
    {
        $this->ingredient('No record');
        $this->ingredient('All null', nutrition: []);
        $this->ingredient('One value', nutrition: ['fat_g' => '0']);
        $this->ingredient('All values', nutrition: [
            'energy_kcal' => '0', 'protein_g' => '0', 'carbohydrates_g' => '0', 'fat_g' => '0',
        ]);

        $total = 0;

        foreach (NutritionStatus::cases() as $status) {
            $items = $this->get_as($this->user, "/api/ingredients?nutrition_status={$status->value}")
                ->json('data.items');
            $total += count($items);

            foreach ($items as $item) {
                $this->assertSame($status->value, $item['nutrition_status'], $item['name']);
            }
        }

        $this->assertSame(4, $total);
    }

    public function test_filters_apply_before_pagination_and_order_is_stable(): void
    {
        $second = $this->ingredient('same');
        $third = $this->ingredient('Same');
        $first = $this->ingredient('Łata');
        $this->ingredient('zzz hidden', active: false);
        $last = $this->ingredient('Zupa');

        $response = $this->get_as($this->user, '/api/ingredients?per_page=2');
        $response->assertJsonPath('data.pagination', ['page' => 1, 'per_page' => 2, 'total' => 4, 'last_page' => 2]);
        $this->assertSame([$first->id, $second->id], $this->ids($response));
        $this->assertSame(
            [$third->id, $last->id],
            $this->ids($this->get_as($this->user, '/api/ingredients?per_page=2&page=2')),
        );
        // Equal names stay ordered by ascending ID in both directions.
        $this->assertSame(
            [$last->id, $second->id, $third->id, $first->id],
            $this->ids($this->get_as($this->user, '/api/ingredients?direction=desc')),
        );
        $this->get_as($this->user, '/api/ingredients?page=9')
            ->assertOk()
            ->assertJsonPath('data.items', [])
            ->assertJsonPath('data.pagination.total', 4);
    }

    public function test_empty_catalog_and_empty_parameters(): void
    {
        $this->get_as($this->user, '/api/ingredients?q=&sort=&page=&per_page=')
            ->assertOk()
            ->assertJsonPath('data.items', [])
            ->assertJsonPath('data.pagination', ['page' => 1, 'per_page' => 20, 'total' => 0, 'last_page' => 1]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidParameters(): array
    {
        return [
            'per_page above limit' => ['per_page=101', 'per_page'],
            'per_page zero' => ['per_page=0', 'per_page'],
            'page zero' => ['page=0', 'page'],
            'page text' => ['page=abc', 'page'],
            'page overflow' => ['page=9999999999999999999', 'page'],
            'unknown sort' => ['sort=id', 'sort'],
            'sql in sort' => ['sort=name%3BDROP', 'sort'],
            'unknown direction' => ['direction=up', 'direction'],
            'unknown status' => ['nutrition_status=none', 'nutrition_status'],
            'array query' => ['q[]=a', 'q'],
            'too long query' => ['q='.str_repeat('a', 101), 'q'],
            'invalid UTF-8' => ['q=%B1', 'q'],
            'unknown parameter' => ['limit=5', 'limit'],
            'admin filter for a user' => ['is_active=false', 'is_active'],
        ];
    }

    #[DataProvider('invalidParameters')]
    public function test_invalid_parameters_are_422(string $query, string $field): void
    {
        $this->get_as($this->user, "/api/ingredients?{$query}")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure(['error' => ['details' => [$field]]]);
    }

    public function test_number_of_queries_does_not_grow_with_the_number_of_products(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get_as($this->admin, '/api/admin/ingredients')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $add = function (string $name): void {
            $ingredient = $this->ingredient($name, aliases: ["{$name} alias"], nutrition: ['fat_g' => '1']);
            IngredientSource::factory()->create(['ingredient_id' => $ingredient->id]);
        };

        $add('One');
        // The first request also creates the auth session.
        $count();
        $single = $count();

        foreach (range(1, 10) as $number) {
            $add("Product {$number}");
        }

        $this->assertSame($single, $count());
    }

    private function get_as(User $user, string $url): TestResponse
    {
        return $this->getJson($url, $this->bearer($user));
    }

    /**
     * @return list<int>
     */
    private function ids(TestResponse $response): array
    {
        return array_column($response->assertOk()->json('data.items'), 'id');
    }

    /**
     * @param  list<string>  $aliases
     * @param  array<string, string>|null  $nutrition
     */
    private function ingredient(string $name, array $aliases = [], ?array $nutrition = null, bool $active = true): Ingredient
    {
        $normalizer = new IngredientNameNormalizer;

        $ingredient = Ingredient::factory()->create([
            'name' => $name,
            'normalized_name' => $normalizer->normalize($name),
            'description' => null,
            'is_active' => $active,
        ]);

        foreach ($aliases as $alias) {
            $ingredient->aliases()->create(['name' => $alias, 'normalized_name' => $normalizer->normalize($alias)]);
        }

        if ($nutrition !== null) {
            $record = new IngredientNutrition($nutrition);
            $record->ingredient_id = $ingredient->id;
            $record->source = 'manual';
            $record->save();
        }

        return $ingredient;
    }
}
