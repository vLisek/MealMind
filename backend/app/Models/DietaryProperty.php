<?php

namespace App\Models;

use App\Enums\DietaryPropertyType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'type',
    'code',
    'name',
    'description',
])]
class DietaryProperty extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DietaryPropertyType::class,
        ];
    }

    /**
     * @return HasMany<IngredientDietaryProperty, $this>
     */
    public function ingredientDietaryProperties(): HasMany
    {
        return $this->hasMany(IngredientDietaryProperty::class);
    }
}
