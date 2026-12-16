<?php

namespace App\Enums;

use App\Exceptions\Ingredients\InvalidDecimalValue;
use App\Services\Ingredients\DecimalParser;

/**
 * The four nutrition values stored per 100 g in `ingredient_nutrition`.
 */
enum NutrientField: string
{
    case EnergyKcal = 'energy_kcal';
    case ProteinG = 'protein_g';
    case CarbohydratesG = 'carbohydrates_g';
    case FatG = 'fat_g';

    private const PRECISION = 12;

    private const SCALE = 4;

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Nutrient ID in USDA FoodData Central. */
    public function fdcId(): string
    {
        return match ($this) {
            self::EnergyKcal => '1008',
            self::ProteinG => '1003',
            self::CarbohydratesG => '1005',
            self::FatG => '1004',
        };
    }

    /** Unit expected in the FDC `nutrient.csv` for this nutrient. */
    public function fdcUnit(): string
    {
        return $this === self::EnergyKcal ? 'KCAL' : 'G';
    }

    /** Highest accepted value per 100 g. */
    public function maxPer100g(): int
    {
        return $this === self::EnergyKcal ? 1000 : 100;
    }

    /**
     * @return string canonical decimal with four places
     *
     * @throws InvalidDecimalValue
     */
    public function parse(string $raw): string
    {
        $value = (new DecimalParser)->parse($raw, self::PRECISION, self::SCALE);

        [$integer, $fraction] = explode('.', $value);
        $max = $this->maxPer100g();

        if ((int) $integer > $max || ((int) $integer === $max && trim($fraction, '0') !== '')) {
            throw new InvalidDecimalValue(InvalidDecimalValue::OUT_OF_RANGE);
        }

        return $value;
    }
}
