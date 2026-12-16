<?php

namespace App\Enums;

use App\Models\IngredientNutrition;

/**
 * Completeness of nutrition data, always derived from the values themselves -
 * there is deliberately no flag in the database. Zero counts as a known value.
 */
enum NutritionStatus: string
{
    case Complete = 'complete';
    case Partial = 'partial';
    case Missing = 'missing';

    public static function fromNutrition(?IngredientNutrition $nutrition): self
    {
        $known = 0;

        foreach (NutrientField::cases() as $field) {
            if ($nutrition?->getAttribute($field->value) !== null) {
                $known++;
            }
        }

        return match ($known) {
            0 => self::Missing,
            count(NutrientField::cases()) => self::Complete,
            default => self::Partial,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
