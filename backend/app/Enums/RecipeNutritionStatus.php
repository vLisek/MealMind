<?php

namespace App\Enums;

enum RecipeNutritionStatus: string
{
    case Complete = 'complete';
    case Partial = 'partial';
    case Unavailable = 'unavailable';
}
