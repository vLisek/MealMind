<?php

namespace App\Enums;

enum NutritionGoal: string
{
    case Maintain = 'maintain';
    case LoseWeight = 'lose_weight';
    case GainMuscle = 'gain_muscle';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
