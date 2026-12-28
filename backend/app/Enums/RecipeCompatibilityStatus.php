<?php

namespace App\Enums;

enum RecipeCompatibilityStatus: string
{
    case Compatible = 'compatible';
    case Unknown = 'unknown';
    case Incompatible = 'incompatible';
}
