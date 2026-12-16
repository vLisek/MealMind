<?php

namespace App\Enums;

enum RecipeSource: string
{
    case Manual = 'manual';
    case TheMealDb = 'themealdb';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
