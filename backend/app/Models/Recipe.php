<?php

namespace App\Models;

use App\Enums\RecipeOwnerType;
use App\Enums\RecipeSource;
use App\Enums\RecipeVisibility;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/*
 * `user_id`, `owner_type`, `source`, `external_id`, and `source_recipe_id`
 * are excluded from mass assignment to protect ownership and provenance.
 */
#[Fillable([
    'title',
    'description',
    'preparation_time_minutes',
    'servings',
    'category_id',
    'visibility',
    'source_metadata',
])]
class Recipe extends Model
{
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'owner_type' => 'user',
        'visibility' => 'private',
        'source' => 'manual',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'owner_type' => RecipeOwnerType::class,
            'visibility' => RecipeVisibility::class,
            'source' => RecipeSource::class,
            'preparation_time_minutes' => 'integer',
            'servings' => 'integer',
            'source_metadata' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<RecipeCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(RecipeCategory::class, 'category_id');
    }

    /**
     * @return HasMany<RecipeIngredient, $this>
     */
    public function ingredients(): HasMany
    {
        return $this->hasMany(RecipeIngredient::class)->orderBy('position');
    }

    /**
     * @return HasMany<RecipeStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(RecipeStep::class)->orderBy('position');
    }

    /**
     * @return BelongsToMany<RecipeTag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(RecipeTag::class, 'recipe_tag', 'recipe_id', 'recipe_tag_id');
    }

    /**
     * @return HasOne<RecipeImage, $this>
     */
    public function image(): HasOne
    {
        return $this->hasOne(RecipeImage::class);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function sourceRecipe(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_recipe_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function copies(): HasMany
    {
        return $this->hasMany(self::class, 'source_recipe_id');
    }

    /**
     * @return HasMany<RecipeRating, $this>
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(RecipeRating::class);
    }

    /**
     * @return HasMany<RecipeComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(RecipeComment::class);
    }
}
