<?php

namespace App\Models;

use App\Enums\DietaryPropertyStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/*
 * `ingredient_id` and `dietary_property_id` are excluded from mass assignment;
 * assign explicitly or through trusted relations.
 */
#[Fillable([
    'status',
    'source',
    'notes',
])]
class IngredientDietaryProperty extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DietaryPropertyStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Ingredient, $this>
     */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    /**
     * @return BelongsTo<DietaryProperty, $this>
     */
    public function dietaryProperty(): BelongsTo
    {
        return $this->belongsTo(DietaryProperty::class);
    }
}
