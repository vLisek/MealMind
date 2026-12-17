<?php

namespace App\Models;

use App\Services\Units\UnitConversionRules;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/*
 * `ingredient_id` and `unit_id` are not mass-assignable; assign explicitly or through relations.
 */
#[Fillable([
    'grams_per_unit',
    'milliliters_per_unit',
    'source',
])]
class IngredientUnitConversion extends Model
{
    use HasFactory;

    /**
     * Rejects data that would override a standard unit factor. Query builder
     * writes skip this; the conversion service ignores such values.
     */
    protected static function booted(): void
    {
        static::saving(function (self $conversion): void {
            $unit = Unit::query()->find($conversion->unit_id);

            if ($unit !== null) {
                UnitConversionRules::assertValid($unit, $conversion->grams_per_unit, $conversion->milliliters_per_unit);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'grams_per_unit' => 'decimal:6',
            'milliliters_per_unit' => 'decimal:6',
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
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
