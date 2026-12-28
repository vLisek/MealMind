<?php

namespace App\Enums;

enum DietaryPropertyStatus: string
{
    case Present = 'present';
    case Absent = 'absent';
    case MayContain = 'may_contain';
    case Unknown = 'unknown';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
