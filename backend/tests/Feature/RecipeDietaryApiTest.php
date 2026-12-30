<?php

namespace Tests\Feature;

use App\Models\DietaryProperty;
use App\Models\Ingredient;
use App\Models\IngredientAlias;
use App\Models\IngredientDietaryProperty;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithRecipeApi;
use Tests\TestCase;

class RecipeDietaryApiTest extends TestCase
{
    use InteractsWithRecipeApi;

    private const WRITER = 'dietary_api_writer';

    private ?User $owner = null;

    private ?User $viewer = null;

    private ?User $admin = null;

    private ?Recipe $recipe = null;

    private ?Ingredient $product = null;

    private ?Unit $unit = null;

    private ?DietaryProperty $property = null;

    private RecipeIngredient $position;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mealmind_test', DB::selectOne('SELECT current_database() AS name')->name);
        $this->assertSame(0, DB::transactionLevel());
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        config(['database.connections.'.self::WRITER => config('database.connections.pgsql')]);

        $this->owner = $this->createApiUser();
        $this->viewer = $this->createApiUser();
        $this->recipe = Recipe::factory()->for($this->owner)->public()->create();
        $this->product = Ingredient::factory()->inactive()->create();
        $this->unit = Unit::factory()->create();
        $this->position = RecipeIngredient::factory()->for($this->recipe)->for($this->product)->for($this->unit)->create();
        $this->property = DietaryProperty::factory()->allergen()->create();
    }

    protected function tearDown(): void
    {
        try {
            DB::purge(self::WRITER);
            $this->recipe?->delete();
            $this->product?->delete();
            $this->unit?->delete();
            $this->property?->delete();
            $this->admin?->delete();
            $this->viewer?->delete();
            $this->owner?->delete();
        } finally {
            parent::tearDown();
        }
    }

    public function test_both_endpoints_follow_the_cookbook_visibility_policy(): void
    {
        $base = "/api/recipes/{$this->recipe->id}";

        // General dietary classification is public for public recipes; compatibility always requires JWT
        $this->getJson("$base/dietary-classification")->assertOk();
        $this->getJson('/api/recipes/999999999/dietary-classification')->assertNotFound();
        $this->getJson("$base/dietary-classification", ['Authorization' => 'Bearer invalid.token.value'])
            ->assertUnauthorized();

        $this->getJson("$base/compatibility")->assertUnauthorized();
        $this->getJson('/api/recipes/999999999/compatibility')->assertUnauthorized();

        $this->admin = $this->createApiUser(admin: true);
        $viewer = $this->bearerHeaders($this->viewer);
        $admin = $this->bearerHeaders($this->admin);
        $owner = $this->bearerHeaders($this->owner);

        // Switching to private immediately hides dietary-classification from guests, other users, and admins
        $this->recipe->update(['visibility' => 'private']);

        $this->getJson("$base/dietary-classification")->assertNotFound()->assertJsonPath('error.code', 'not_found');
        foreach (['dietary-classification', 'compatibility'] as $endpoint) {
            $this->getJson("$base/$endpoint", $viewer)->assertNotFound()->assertJsonPath('error.code', 'not_found');
            $this->getJson("$base/$endpoint", $admin)->assertNotFound();
            $this->getJson("/api/recipes/999999999/$endpoint", $owner)->assertNotFound();
            $this->getJson("$base/$endpoint", $owner)->assertOk();
        }

        // Switching back to public restores guest read access to general classification while keeping compatibility JWT-only
        $this->recipe->update(['visibility' => 'public']);
        $this->getJson("$base/dietary-classification")->assertOk();
        $this->getJson("$base/compatibility")->assertUnauthorized();
    }

    public function test_responses_report_incomplete_evidence_and_read_current_assignments_positions_and_profile(): void
    {
        $this->owner->profile()->updateOrCreate([], ['allergies' => [$this->property->code]]);
        $this->viewer->profile()->updateOrCreate([], ['food_restrictions' => ['dietary fixture alias'], 'food_preferences' => ['quick']]);
        IngredientAlias::factory()->for($this->product)->create(['normalized_name' => 'dietary fixture alias']);
        $assignment = IngredientDietaryProperty::factory()->for($this->product)->for($this->property)
            ->create(['status' => 'may_contain', 'source' => 'label:test']);
        $descriptive = RecipeIngredient::factory()->for($this->recipe)->unparsed()->create();
        $viewer = $this->bearerHeaders($this->viewer);
        $owner = $this->bearerHeaders($this->owner);
        $base = "/api/recipes/{$this->recipe->id}";

        $general = $this->getJson("$base/dietary-classification", $viewer)->assertOk()
            ->assertJsonPath('data.recipe_id', $this->recipe->id)
            ->assertJsonMissingPath('data.requirements')->assertJsonMissingPath('data.preferences');
        $generalForGuest = $this->getJson("$base/dietary-classification")->assertOk();
        $generalForOwner = $this->getJson("$base/dietary-classification", $owner)->assertOk();
        $this->assertSame($general->json(), $generalForGuest->json());
        $this->assertSame($general->json(), $generalForOwner->json());
        $property = collect($general->json('data.properties'))->firstWhere('code', $this->property->code);
        $this->assertSame('may_contain', $property['status']);
        $this->assertTrue($property['incomplete']);
        $this->assertFalse($property['has_conflict']);
        $this->assertSame([$this->position->id], $property['decisive_recipe_ingredient_ids']);
        $this->assertSame(['direct', 'missing_ingredient'], array_column($property['reasons'], 'kind'));
        $this->assertSame('label:test', $property['reasons'][0]['source']);

        $this->getJson("$base/compatibility", $owner)->assertOk()
            ->assertJsonPath('data.requirements.0.reason', 'potential_presence');
        $personal = $this->getJson("$base/compatibility?user_id={$this->owner->id}", $viewer)->assertOk()
            ->assertJsonPath('data.status', 'incompatible')
            ->assertJsonPath('data.requirements.0.reason', 'restricted_product_present')
            ->assertJsonPath('data.requirements.0.product_id', $this->product->id)
            ->assertJsonPath('data.preferences.0.value', 'quick')
            ->assertJsonPath('data.preferences.0.fulfilled', null);
        $this->assertStringContainsString('no-store', $personal->headers->get('Cache-Control'));

        $this->viewer->profile()->update(['food_restrictions' => ['ingredient:'.$this->product->id]]);
        $this->getJson("$base/compatibility", $viewer)->assertJsonPath('data.requirements.0.reason', 'restricted_product_present');
        $this->viewer->profile()->update(['food_restrictions' => [], 'allergies' => [$this->property->code]]);
        $assignment->update(['status' => 'absent']);
        $this->getJson("$base/compatibility", $viewer)->assertJsonPath('data.status', 'unknown');
        $descriptive->delete();
        $this->getJson("$base/compatibility", $viewer)->assertJsonPath('data.status', 'compatible');
    }

    public function test_concurrent_visibility_and_dietary_changes_do_not_mix_snapshots(): void
    {
        $this->viewer->profile()->updateOrCreate([], ['allergies' => [$this->property->code]]);
        $assignment = IngredientDietaryProperty::factory()->for($this->product)->for($this->property)->present()->create();
        $viewer = $this->bearerHeaders($this->viewer);
        $request = "/api/recipes/{$this->recipe->id}/compatibility";
        $committed = false;

        DB::listen(function (QueryExecuted $event) use (&$committed, $assignment): void {
            if ($committed || $event->connectionName !== DB::getDefaultConnection() || ! str_contains($event->sql, 'from "recipes"')) {
                return;
            }

            $writer = DB::connection(self::WRITER);
            $writer->transaction(function () use ($writer, $assignment): void {
                $writer->table('recipes')->where('id', $this->recipe->id)->update(['visibility' => 'private']);
                $writer->table('ingredient_dietary_properties')->where('id', $assignment->id)->update(['status' => 'absent']);
                $writer->table('recipe_ingredients')->where('id', $this->position->id)->delete();
                $writer->table('user_profiles')->where('user_id', $this->viewer->id)->update(['allergies' => '[]']);
            });
            $committed = true;
        });

        $this->getJson($request, $viewer)->assertOk()
            ->assertJsonPath('data.status', 'incompatible')
            ->assertJsonPath('data.requirements.0.recipe_ingredient_ids', [$this->position->id]);
        $this->assertTrue($committed);
        $this->getJson($request, $viewer)->assertNotFound();
    }
}
