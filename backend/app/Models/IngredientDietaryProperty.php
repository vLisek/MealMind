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

    public function effectiveStatus(): DietaryPropertyStatus
    {
        return $this->source !== null && self::normalizeSource($this->source) !== null
            ? $this->status
            : DietaryPropertyStatus::Unknown;
    }

    public static function normalizeSource(string $source): ?string
    {
        // Unicode White_Space, independent of the runtime locale. The database CHECK uses the same set.
        $space = '[\x{0009}-\x{000D}\x{0020}\x{0085}\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}]';
        $source = preg_replace("/\A{$space}+|{$space}+\z/u", '', $source);
        if ($source === null || $source === '' || mb_strlen($source, 'UTF-8') > 255 || preg_match('/\p{Cc}/u', $source) === 1) {
            return null;
        }

        return $source;
    }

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
