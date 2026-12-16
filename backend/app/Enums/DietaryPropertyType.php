<?php

namespace App\Enums;

enum DietaryPropertyType: string
{
    case Diet = 'diet';
    case Allergen = 'allergen';
    case Intolerance = 'intolerance';
    case Restriction = 'restriction';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
