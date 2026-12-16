<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Services\Ingredients\IngredientCandidateFinder;
use App\Services\Ingredients\IngredientNameNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IngredientCandidateFinderTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_candidate_is_returned_once_and_ordered_by_id(): void
    {
        $byName = $this->ingredient('Mąka pszenna', ['Mąka pszenna typ 500']);
        $byAlias = $this->ingredient('Wheat flour', ['MĄKA  PSZENNA', 'maka pszenna inaczej']);
        $this->ingredient('Mąka żytnia');

        $found = $this->finder()->findExact(' maka PSZENNA ');

        $this->assertSame([$byName->id, $byAlias->id], $found->modelKeys());
    }

    public function test_partial_names_do_not_match(): void
    {
        $this->ingredient('Milk, whole');

        $this->assertCount(0, $this->finder()->findExact('Milk'));
    }

    public function test_inactive_products_are_skipped_unless_requested(): void
    {
        $inactive = $this->ingredient('Cukier', active: false);

        $this->assertCount(0, $this->finder()->findExact('cukier'));
        $this->assertSame([$inactive->id], $this->finder()->findExact('cukier', activeOnly: false)->modelKeys());
    }

    public function test_blank_and_wildcard_input_matches_nothing(): void
    {
        $this->ingredient('Sól');

        foreach (['', " \u{00A0} ", '%', '_', 's_l'] as $input) {
            $this->assertCount(0, $this->finder()->findExact($input), "Input: {$input}");
        }
    }

    public function test_normalized_form_satisfies_the_database_constraints(): void
    {
        $ingredient = $this->ingredient("\u{00A0}Śmietana\u{3000}30%\u{200B}");

        $this->assertSame('smietana 30%', $ingredient->fresh()->normalized_name);
    }

    private function finder(): IngredientCandidateFinder
    {
        return app(IngredientCandidateFinder::class);
    }

    /**
     * @param  list<string>  $aliases
     */
    private function ingredient(string $name, array $aliases = [], bool $active = true): Ingredient
    {
        $normalizer = new IngredientNameNormalizer;

        $ingredient = Ingredient::factory()->create([
            'name' => $name,
            'normalized_name' => $normalizer->normalize($name),
            'is_active' => $active,
        ]);

        foreach ($aliases as $alias) {
            $ingredient->aliases()->create([
                'name' => $alias,
                'normalized_name' => $normalizer->normalize($alias),
            ]);
        }

        return $ingredient;
    }
}
