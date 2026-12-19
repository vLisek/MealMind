<?php

namespace Tests\Unit\Services\Recipes;

use App\Enums\RecipeNutritionStatus;
use App\Models\IngredientNutrition;
use App\Services\Recipes\RecipeNutritionTotals;
use Brick\Math\BigRational;
use PHPUnit\Framework\TestCase;

class RecipeNutritionTotalsTest extends TestCase
{
    public function test_uses_catalogue_energy_and_keeps_fractional_totals_and_scaling_exact(): void
    {
        $totals = new RecipeNutritionTotals(2);
        $nutrition = new IngredientNutrition([
            'energy_kcal' => '150',
            'protein_g' => '12',
            'carbohydrates_g' => '20',
            'fat_g' => '2',
        ]);

        $this->assertSame([], $totals->add($nutrition, BigRational::of('250.25')));
        $totals->add($nutrition, BigRational::of('0.25'));

        $total = $totals->forFactor(BigRational::of(1));
        $this->assertSame(RecipeNutritionStatus::Complete, $total->status);
        foreach ([
            'energy_kcal' => '375.75',
            'protein_g' => '30.06',
            'carbohydrates_g' => '50.1',
            'fat_g' => '5.01',
        ] as $field => $expected) {
            $this->assertTrue($total->nutrients[$field]['value']->isEqualTo($expected), $field);
        }

        $reduced = $totals->forFactor(BigRational::of('1/7'));
        $increased = $totals->forFactor(BigRational::of('10/7'));
        $this->assertTrue($reduced->nutrients['fat_g']['value']->isEqualTo('501/700'));
        $this->assertTrue($increased->nutrients['fat_g']['value']->isEqualTo('501/70'));
    }

    public function test_zero_and_missing_values_are_independent_for_every_nutrient(): void
    {
        $totals = new RecipeNutritionTotals(2);
        $first = new IngredientNutrition(['energy_kcal' => '40', 'protein_g' => '0', 'fat_g' => '1']);
        $second = new IngredientNutrition(['energy_kcal' => '20', 'fat_g' => '0']);

        $this->assertSame(['carbohydrates_g'], $totals->add($first, BigRational::of(100)));
        $this->assertSame(['protein_g', 'carbohydrates_g'], $totals->add($second, BigRational::of(100)));

        $total = $totals->forFactor(BigRational::of(1));
        $this->assertSame(RecipeNutritionStatus::Partial, $total->status);
        $this->assertSame(RecipeNutritionStatus::Complete, $total->nutrients['fat_g']['status']);
        $this->assertSame(RecipeNutritionStatus::Partial, $total->nutrients['protein_g']['status']);
        $this->assertTrue($total->nutrients['protein_g']['value']->isZero());
        $this->assertSame(
            ['value' => null, 'status' => RecipeNutritionStatus::Unavailable],
            $total->nutrients['carbohydrates_g'],
        );
        $this->assertSame(RecipeNutritionStatus::Unavailable, $totals->forFactor(null)->status);
    }
}
