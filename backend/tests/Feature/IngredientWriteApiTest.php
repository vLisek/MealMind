<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\IngredientNutrition;
use App\Models\IngredientSource;
use App\Models\RecipeIngredient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\AuthenticatesWithJwt;
use Tests\TestCase;

class IngredientWriteApiTest extends TestCase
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

    public function test_guests_and_regular_users_cannot_change_the_catalog(): void
    {
        $id = $this->create(['name' => 'Salt'])->json('data.id');
        $before = $this->snapshot();

        $this->postJson('/api/admin/ingredients', ['name' => 'X'])->assertStatus(401);
        $this->patchJson("/api/admin/ingredients/{$id}", ['name' => 'X'])->assertStatus(401);
        $this->deleteJson("/api/admin/ingredients/{$id}")->assertStatus(401);

        $headers = $this->bearer($this->user);
        $this->postJson('/api/admin/ingredients', ['name' => 'X'], $headers)->assertStatus(403);
        // Forbidden comes before validation.
        $this->postJson('/api/admin/ingredients', ['id' => 5], $headers)->assertStatus(403);
        $this->patchJson("/api/admin/ingredients/{$id}", ['name' => 'X'], $headers)->assertStatus(403);
        $this->deleteJson("/api/admin/ingredients/{$id}", [], $headers)->assertStatus(403);

        $this->assertSame($before, $this->snapshot());
    }

    public function test_a_manual_product_is_created_with_201(): void
    {
        $response = $this->create([
            'name' => '  Masło  Extra ',
            'description' => "Linia 1\nLinia 2",
            'density_g_per_ml' => '0.911',
            'aliases' => [['name' => 'Butter', 'locale' => 'en'], ['name' => 'Masełko']],
            'nutrition' => ['energy_kcal' => '735', 'fat_g' => '0'],
        ])->assertStatus(201);

        $response->assertJsonPath('data.name', 'Masło  Extra')
            ->assertJsonPath('data.origin', 'manual')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.density_g_per_ml', '0.911000')
            ->assertJsonPath('data.description', "Linia 1\nLinia 2")
            ->assertJsonPath('data.aliases', [['name' => 'Butter', 'locale' => 'en'], ['name' => 'Masełko', 'locale' => null]])
            ->assertJsonPath('data.nutrition_source', 'manual')
            ->assertJsonPath('data.nutrition_status', 'partial')
            ->assertJsonPath('data.sources', []);
        $this->assertSame(
            ['energy_kcal' => '735.0000', 'protein_g' => null, 'carbohydrates_g' => null, 'fat_g' => '0.0000'],
            $response->json('data.nutrition'),
        );
        $this->assertSame('maslo extra', Ingredient::query()->sole()->normalized_name);
    }

    public function test_a_product_without_nutrition_has_no_record(): void
    {
        $this->create(['name' => 'A', 'nutrition' => null])
            ->assertStatus(201)
            ->assertJsonPath('data.nutrition', null);
        $this->create(['name' => 'B'])->assertStatus(201);

        $this->assertSame(0, IngredientNutrition::query()->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'missing name' => [['is_active' => true], 'name'],
            'null name' => [['name' => null], 'name'],
            'empty name' => [['name' => ''], 'name'],
            'invisible name' => [['name' => "\u{200B}\u{00A0}"], 'name'],
            'control character in name' => [['name' => "a\x00b"], 'name'],
            'too long name' => [['name' => str_repeat('a', 256)], 'name'],
            'name too long after normalization' => [['name' => str_repeat('ﷺ', 20)], 'name'],
            'long description' => [['name' => 'A', 'description' => str_repeat('a', 2001)], 'description'],
            'NUL in description' => [['name' => 'A', 'description' => "a\x00"], 'description'],
            'density zero' => [['name' => 'A', 'density_g_per_ml' => '0.000'], 'density_g_per_ml'],
            'density negative' => [['name' => 'A', 'density_g_per_ml' => '-1'], 'density_g_per_ml'],
            'density seven places' => [['name' => 'A', 'density_g_per_ml' => '1.0000001'], 'density_g_per_ml'],
            'density as number' => [['name' => 'A', 'density_g_per_ml' => 1.5], 'density_g_per_ml'],
            'is_active text' => [['name' => 'A', 'is_active' => 'true'], 'is_active'],
            'aliases null' => [['name' => 'A', 'aliases' => null], 'aliases'],
            'aliases object' => [['name' => 'A', 'aliases' => ['x' => ['name' => 'b']]], 'aliases'],
            'too many aliases' => [['name' => 'A', 'aliases' => array_fill(0, 31, ['name' => 'b'])], 'aliases'],
            'alias as string' => [['name' => 'A', 'aliases' => ['b']], 'aliases.0'],
            'alias without name' => [['name' => 'A', 'aliases' => [['locale' => 'pl']]], 'aliases.0.name'],
            'unknown locale' => [['name' => 'A', 'aliases' => [['name' => 'b', 'locale' => 'de']]], 'aliases.0.locale'],
            'duplicate alias' => [
                ['name' => 'A', 'aliases' => [['name' => 'Łój', 'locale' => 'pl'], ['name' => ' loj ', 'locale' => 'en']]],
                'aliases.1.name',
            ],
            'normalized alias sent by client' => [
                ['name' => 'A', 'aliases' => [['name' => 'b', 'normalized_name' => 'c']]],
                'aliases.0.normalized_name',
            ],
            'nutrition as list' => [['name' => 'A', 'nutrition' => ['1']], 'nutrition'],
            'nutrition number' => [['name' => 'A', 'nutrition' => ['fat_g' => 1]], 'nutrition.fat_g'],
            'nutrition empty string' => [['name' => 'A', 'nutrition' => ['fat_g' => '']], 'nutrition.fat_g'],
            'nutrition with comma' => [['name' => 'A', 'nutrition' => ['fat_g' => '1,5']], 'nutrition.fat_g'],
            'nutrition five places' => [['name' => 'A', 'nutrition' => ['fat_g' => '1.00001']], 'nutrition.fat_g'],
            'macro above 100' => [['name' => 'A', 'nutrition' => ['protein_g' => '100.1']], 'nutrition.protein_g'],
            'energy above 1000' => [['name' => 'A', 'nutrition' => ['energy_kcal' => '1001']], 'nutrition.energy_kcal'],
            'client sets nutrition source' => [['name' => 'A', 'nutrition' => ['source' => 'usda_fdc']], 'nutrition.source'],
            'client sets id' => [['name' => 'A', 'id' => 77], 'id'],
            'client sets origin' => [['name' => 'A', 'origin' => 'usda_fdc'], 'origin'],
            'client sets sources' => [['name' => 'A', 'sources' => []], 'sources'],
            'client sets normalized name' => [['name' => 'A', 'normalized_name' => 'b'], 'normalized_name'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_payload_is_rejected_and_writes_nothing(array $payload, string $field): void
    {
        $response = $this->create($payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed');

        $this->assertArrayHasKey($field, $response->json('error.details'));
        $this->assertSame(0, Ingredient::query()->count());
    }

    public function test_the_body_must_be_a_json_object(): void
    {
        foreach (['text/plain', 'application/x-www-form-urlencoded'] as $type) {
            $this->raw('POST', '/api/admin/ingredients', '{"name":"A"}', $type)->assertStatus(422);
        }

        $this->raw('POST', '/api/admin/ingredients', '[{"name":"A"}]')->assertStatus(422);
        $this->raw('POST', '/api/admin/ingredients', '{"name":')->assertStatus(400);
        $this->assertSame(0, Ingredient::query()->count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonObjectBodies(): array
    {
        return [
            'empty array' => ['[]'],
            'list of objects' => ['[{"name":"B"}]'],
            'string' => ['"name"'],
            'number' => ['1'],
            'boolean' => ['true'],
            'null' => ['null'],
        ];
    }

    #[DataProvider('nonObjectBodies')]
    public function test_a_body_that_is_not_an_object_is_rejected(string $body): void
    {
        $ingredient = $this->imported();
        $before = $this->snapshot();

        foreach ([['POST', ''], ['PATCH', "/{$ingredient->id}"]] as [$method, $path]) {
            $this->raw($method, "/api/admin/ingredients{$path}", $body)
                ->assertStatus(422)
                ->assertJsonPath('error.code', 'validation_failed')
                ->assertJsonStructure(['error' => ['details' => ['body']]]);
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_an_empty_object_is_a_patch_without_changes(): void
    {
        $ingredient = $this->imported();
        $before = $this->snapshot();
        $this->travel(1)->days();

        $this->raw('PATCH', "/api/admin/ingredients/{$ingredient->id}", '{}')->assertOk();

        $this->assertSame($before, $this->snapshot());
    }

    /**
     * @return array<string, array{string|null, string|null}>
     */
    public static function precisionContract(): array
    {
        return [
            'extra trailing zeros' => ['1.500000', '1.5000'],
            'exactly the scale' => ['1.1234', '1.1234'],
            'zero' => ['0', '0.0000'],
            'no data' => [null, null],
        ];
    }

    #[DataProvider('precisionContract')]
    public function test_decimals_keep_the_precision_contract(?string $sent, ?string $stored): void
    {
        $this->create(['name' => 'A', 'nutrition' => ['fat_g' => $sent]])
            ->assertStatus(201)
            ->assertJsonPath('data.nutrition.fat_g', $stored);
    }

    public function test_more_precision_than_the_scale_is_rejected_without_rounding(): void
    {
        $this->create(['name' => 'A', 'nutrition' => ['fat_g' => '1.12345']])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['nutrition.fat_g']]]);

        $this->assertSame(0, Ingredient::query()->count());
    }

    public function test_patch_changes_only_the_given_fields(): void
    {
        $id = $this->create([
            'name' => 'Oil',
            'description' => 'Opis',
            'density_g_per_ml' => '0.92',
            'aliases' => [['name' => 'Olej', 'locale' => 'pl']],
            'nutrition' => ['fat_g' => '100'],
        ])->json('data.id');

        $this->raw('PATCH', "/api/admin/ingredients/{$id}", '{}')
            ->assertOk()
            ->assertJsonPath('data.description', 'Opis');

        $this->patch_as($id, ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.name', 'Oil')
            ->assertJsonPath('data.density_g_per_ml', '0.920000')
            ->assertJsonPath('data.aliases', [['name' => 'Olej', 'locale' => 'pl']])
            ->assertJsonPath('data.nutrition.fat_g', '100.0000');

        $this->patch_as($id, ['description' => null, 'density_g_per_ml' => null, 'aliases' => []])
            ->assertOk()
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.density_g_per_ml', null)
            ->assertJsonPath('data.aliases', [])
            ->assertJsonPath('data.is_active', false);

        $this->patch_as($id, ['name' => 'Żółty olej'])->assertOk();
        $this->assertSame('zolty olej', Ingredient::query()->sole()->normalized_name);

        $this->patch_as($id, ['name' => null])->assertStatus(422);
    }

    public function test_sending_unchanged_data_does_not_touch_timestamps_or_take_over_nutrition(): void
    {
        $ingredient = $this->imported();
        $before = $this->snapshot();
        $this->travel(1)->days();

        $this->patch_as($ingredient->id, [
            'name' => 'Butter',
            'aliases' => [],
            // Numerically equal values are not a change.
            'nutrition' => ['energy_kcal' => '717', 'fat_g' => '81.11000'],
        ])->assertOk()->assertJsonPath('data.nutrition_source', 'usda_fdc');

        $this->patch_as($ingredient->id, ['nutrition' => new \stdClass])->assertOk();

        $this->assertSame($before, $this->snapshot());
    }

    /**
     * @return array<string, array{array<string, string|null>}>
     */
    public static function realChanges(): array
    {
        return [
            'another value' => [['fat_g' => '80']],
            'zero instead of unknown' => [['protein_g' => '0']],
            'unknown instead of a value' => [['fat_g' => null]],
        ];
    }

    /**
     * @param  array<string, string|null>  $nutrition
     */
    #[DataProvider('realChanges')]
    public function test_a_real_change_takes_over_the_whole_set_and_keeps_the_source_link(array $nutrition): void
    {
        $ingredient = $this->imported();

        $this->patch_as($ingredient->id, ['nutrition' => $nutrition])
            ->assertOk()
            ->assertJsonPath('data.nutrition_source', 'manual')
            ->assertJsonPath('data.nutrition.energy_kcal', '717.0000')
            ->assertJsonPath('data.origin', 'usda_fdc')
            ->assertJsonCount(1, 'data.sources');

        $this->assertNull($ingredient->nutrition()->sole()->ingredient_source_id);
    }

    public function test_null_nutrition_keeps_a_manual_record_with_four_nulls(): void
    {
        $ingredient = $this->imported();

        $this->patch_as($ingredient->id, ['nutrition' => null])
            ->assertOk()
            ->assertJsonPath('data.nutrition_source', 'manual')
            ->assertJsonPath('data.nutrition_status', 'missing');

        $record = $ingredient->nutrition()->sole();
        $this->assertNull($record->ingredient_source_id);
        $this->assertSame([null, null, null, null], [
            $record->energy_kcal, $record->protein_g, $record->carbohydrates_g, $record->fat_g,
        ]);

        $manual = $this->create(['name' => 'Manual'])->json('data.id');
        $this->patch_as($manual, ['nutrition' => ['fat_g' => null]])->assertJsonPath('data.nutrition', null);
        $this->patch_as($manual, ['nutrition' => null])->assertJsonPath('data.nutrition_source', 'manual');
    }

    public function test_a_failure_in_the_middle_leaves_nothing_changed(): void
    {
        $id = $this->create(['name' => 'A', 'aliases' => [['name' => 'Old']]])->json('data.id');
        $before = $this->snapshot();

        IngredientNutrition::creating(function (): void {
            throw new RuntimeException('Simulated failure');
        });

        $change = ['name' => 'B', 'aliases' => [['name' => 'New']], 'nutrition' => ['fat_g' => '1']];
        $this->patch_as($id, $change)->assertStatus(500)->assertJsonPath('error.code', 'internal_error');
        $this->create(['name' => 'C', 'aliases' => [['name' => 'D']], 'nutrition' => ['fat_g' => '1']])
            ->assertStatus(500);

        $this->assertSame($before, $this->snapshot());
    }

    public function test_an_unused_product_is_deleted_with_its_data(): void
    {
        $ingredient = $this->imported();

        $this->delete_as($ingredient->id)->assertOk()->assertExactJson(['data' => ['success' => true]]);

        $this->assertSame(0, Ingredient::query()->count());
        $this->assertSame(0, IngredientSource::query()->count());
        $this->assertSame(0, IngredientNutrition::query()->count());
        $this->delete_as($ingredient->id)->assertStatus(404);
    }

    public function test_a_used_product_gives_409_and_can_be_deactivated_instead(): void
    {
        $ingredient = $this->imported();
        $line = RecipeIngredient::factory()->create(['ingredient_id' => $ingredient->id]);

        $this->delete_as($ingredient->id)
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ingredient_in_use')
            ->assertDontSee('SQLSTATE');

        $this->patch_as($ingredient->id, ['is_active' => false])->assertOk();
        $this->assertSame($ingredient->id, $line->fresh()->ingredient_id);
        $this->assertSame(1, IngredientNutrition::query()->count());
    }

    public function test_a_reference_added_after_the_check_still_gives_409(): void
    {
        $ingredient = $this->imported();
        $line = RecipeIngredient::factory()->create();

        Ingredient::deleting(function (Ingredient $deleted) use ($line): void {
            DB::table('recipe_ingredients')->where('id', $line->id)->update(['ingredient_id' => $deleted->id]);
        });

        $this->delete_as($ingredient->id)
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ingredient_in_use');

        $this->assertSame(1, Ingredient::query()->whereKey($ingredient->id)->count());
    }

    /** A product as the USDA import leaves it. */
    private function imported(): Ingredient
    {
        $ingredient = Ingredient::factory()->create([
            'name' => 'Butter',
            'normalized_name' => 'butter',
            'description' => null,
        ]);
        $source = IngredientSource::factory()->create(['ingredient_id' => $ingredient->id]);
        IngredientNutrition::factory()->fromSource($source)->create([
            'energy_kcal' => '717',
            'protein_g' => null,
            'carbohydrates_g' => '0',
            'fat_g' => '81.11',
        ]);

        return $ingredient;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function create(array $payload): TestResponse
    {
        return $this->postJson('/api/admin/ingredients', $payload, $this->bearer($this->admin));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function patch_as(int $id, array $payload): TestResponse
    {
        return $this->patchJson("/api/admin/ingredients/{$id}", $payload, $this->bearer($this->admin));
    }

    private function delete_as(int $id): TestResponse
    {
        return $this->deleteJson("/api/admin/ingredients/{$id}", [], $this->bearer($this->admin));
    }

    private function raw(string $method, string $url, string $body, string $type = 'application/json'): TestResponse
    {
        return $this->call($method, $url, server: $this->transformHeadersToServerVars(
            $this->bearer($this->admin) + ['Content-Type' => $type, 'Accept' => 'application/json'],
        ), content: $body);
    }

    private function snapshot(): string
    {
        return json_encode([
            DB::table('ingredients')->orderBy('id')->get(),
            DB::table('ingredient_aliases')->orderBy('id')->get(),
            DB::table('ingredient_sources')->orderBy('id')->get(),
            DB::table('ingredient_nutrition')->orderBy('ingredient_id')->get(),
        ]);
    }
}
