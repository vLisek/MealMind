<?php

namespace Tests\Unit\Services\Ingredients;

use App\Enums\NutrientField;
use App\Enums\NutritionStatus;
use App\Exceptions\Ingredients\InvalidDecimalValue;
use App\Models\IngredientNutrition;
use App\Services\Ingredients\DecimalParser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NutrientValueTest extends TestCase
{
    /**
     * @return array<string, array{NutrientField, string, string}>
     */
    public static function validValues(): array
    {
        return [
            'zero stays zero' => [NutrientField::FatG, '0', '0.0000'],
            'zero with decimals' => [NutrientField::FatG, '0.00', '0.0000'],
            'two places' => [NutrientField::ProteinG, '5.88', '5.8800'],
            'four places' => [NutrientField::ProteinG, '0.1234', '0.1234'],
            'trailing zeros beyond scale' => [NutrientField::ProteinG, '1.500000', '1.5000'],
            'leading zeros' => [NutrientField::ProteinG, '007.5', '7.5000'],
            'macro upper bound' => [NutrientField::CarbohydratesG, '100', '100.0000'],
            'energy above 100' => [NutrientField::EnergyKcal, '902', '902.0000'],
            'energy upper bound' => [NutrientField::EnergyKcal, '1000.0000', '1000.0000'],
        ];
    }

    #[DataProvider('validValues')]
    public function test_value_is_returned_in_canonical_form(NutrientField $field, string $raw, string $expected): void
    {
        $this->assertSame($expected, $field->parse($raw));
    }

    /**
     * @return array<string, array{NutrientField, string, string}>
     */
    public static function invalidValues(): array
    {
        $energy = NutrientField::EnergyKcal;
        $fat = NutrientField::FatG;

        return [
            'empty' => [$fat, '', InvalidDecimalValue::NOT_NUMERIC],
            'text' => [$fat, 'abc', InvalidDecimalValue::NOT_NUMERIC],
            'NaN' => [$fat, 'NaN', InvalidDecimalValue::NOT_NUMERIC],
            'Infinity' => [$fat, 'Infinity', InvalidDecimalValue::NOT_NUMERIC],
            'negative infinity' => [$fat, '-Infinity', InvalidDecimalValue::NOT_NUMERIC],
            'exponent' => [$fat, '1e2', InvalidDecimalValue::NOT_NUMERIC],
            'decimal comma' => [$fat, '1,5', InvalidDecimalValue::NOT_NUMERIC],
            'plus sign' => [$fat, '+1', InvalidDecimalValue::NOT_NUMERIC],
            'missing integer part' => [$fat, '.5', InvalidDecimalValue::NOT_NUMERIC],
            'missing fraction' => [$fat, '5.', InvalidDecimalValue::NOT_NUMERIC],
            'surrounding space' => [$fat, ' 5', InvalidDecimalValue::NOT_NUMERIC],
            'trailing newline' => [$fat, "5\n", InvalidDecimalValue::NOT_NUMERIC],
            'non-ASCII digits' => [$fat, '١', InvalidDecimalValue::NOT_NUMERIC],
            'negative' => [$fat, '-0.1', InvalidDecimalValue::NEGATIVE],
            'negative zero' => [$fat, '-0', InvalidDecimalValue::NEGATIVE],
            'five places' => [$fat, '1.00001', InvalidDecimalValue::TOO_PRECISE],
            'macro just above bound' => [$fat, '100.0001', InvalidDecimalValue::OUT_OF_RANGE],
            'energy just above bound' => [$energy, '1000.0001', InvalidDecimalValue::OUT_OF_RANGE],
            'beyond column precision' => [$energy, '123456789', InvalidDecimalValue::OUT_OF_RANGE],
            'beyond integer range of PHP' => [$energy, str_repeat('9', 40), InvalidDecimalValue::OUT_OF_RANGE],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_value_is_rejected_with_a_reason(NutrientField $field, string $raw, string $reason): void
    {
        try {
            $field->parse($raw);
        } catch (InvalidDecimalValue $e) {
            $this->assertSame($reason, $e->reason);

            return;
        }

        $this->fail('Expected the value to be rejected.');
    }

    public function test_parser_respects_another_column_scale(): void
    {
        // Density is NUMERIC(12,6).
        $this->assertSame('0.920000', (new DecimalParser)->parse('0.92', 12, 6));
    }

    public function test_completeness_is_derived_from_known_values(): void
    {
        $this->assertSame(NutritionStatus::Missing, NutritionStatus::fromNutrition(null));
        $this->assertSame(NutritionStatus::Missing, NutritionStatus::fromNutrition(new IngredientNutrition));
        $this->assertSame(
            NutritionStatus::Partial,
            NutritionStatus::fromNutrition(new IngredientNutrition(['energy_kcal' => '0'])),
        );
        $this->assertSame(
            NutritionStatus::Complete,
            NutritionStatus::fromNutrition(new IngredientNutrition([
                'energy_kcal' => '0',
                'protein_g' => '0',
                'carbohydrates_g' => '0',
                'fat_g' => '0',
            ])),
        );
    }
}
