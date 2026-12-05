<?php

namespace App\Models;

use Database\Factories\UserProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/*
 * `user_id` nie jest mass-assignable — ustawiany jest przez relację
 * (`$user->profile()->create(...)`) albo jawnie.
 */
#[Fillable([
    'diet_type',
    'allergies',
    'intolerances',
    'food_preferences',
    'food_restrictions',
    'nutrition_goal',
    'daily_calorie_target',
    'protein_target_g',
    'carbohydrate_target_g',
    'fat_target_g',
])]
class UserProfile extends Model
{
    /** @use HasFactory<UserProfileFactory> */
    use HasFactory;

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'int';

    /**
     * Domyślne wartości zgodne z domyślnymi wartościami w bazie danych.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'allergies' => '[]',
        'intolerances' => '[]',
        'food_preferences' => '[]',
        'food_restrictions' => '[]',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'allergies' => 'array',
            'intolerances' => 'array',
            'food_preferences' => 'array',
            'food_restrictions' => 'array',
            'daily_calorie_target' => 'integer',
            'protein_target_g' => 'decimal:2',
            'carbohydrate_target_g' => 'decimal:2',
            'fat_target_g' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
