<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/*
 * Pola `role` i `auth_version` celowo NIE są mass-assignable: zmieniamy je
 * wyłącznie jawnie w kodzie serwerowym (np. forceFill / stany fabryki).
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'auth_version'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Domyślne wartości zgodne z domyślnymi wartościami w bazie danych.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => 'user',
        'auth_version' => 0,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'auth_version' => 'integer',
        ];
    }

    /**
     * Adres e-mail jest normalizowany: bez otaczających białych znaków
     * (także Unicode), małe litery. Obsługiwany format po normalizacji to
     * ASCII bez białych znaków — resztę odrzuca ograniczenie CHECK w bazie.
     */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $value === null
                ? null
                : static::normalizeEmail($value),
        );
    }

    public static function normalizeEmail(string $email): string
    {
        $trimmed = preg_replace('/^[\p{Z}\s\p{Cc}\p{Cf}]+|[\p{Z}\s\p{Cc}\p{Cf}]+$/u', '', $email) ?? trim($email);

        return mb_strtolower($trimmed);
    }

    /**
     * @return HasOne<UserProfile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    /**
     * @return HasMany<AuthSession, $this>
     */
    public function authSessions(): HasMany
    {
        return $this->hasMany(AuthSession::class);
    }

    /**
     * @return HasMany<TaskRun, $this>
     */
    public function taskRuns(): HasMany
    {
        return $this->hasMany(TaskRun::class);
    }

    /**
     * @return HasOne<UserTwoFactor, $this>
     */
    public function twoFactor(): HasOne
    {
        return $this->hasOne(UserTwoFactor::class);
    }

    /**
     * @return HasMany<TwoFactorRecoveryCode, $this>
     */
    public function recoveryCodes(): HasMany
    {
        return $this->hasMany(TwoFactorRecoveryCode::class);
    }

    /**
     * @return HasMany<AuthChallenge, $this>
     */
    public function authChallenges(): HasMany
    {
        return $this->hasMany(AuthChallenge::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /**
     * @return HasMany<Recipe, $this>
     */
    public function recipes(): HasMany
    {
        return $this->hasMany(Recipe::class);
    }

    /**
     * @return HasMany<RecipeRating, $this>
     */
    public function recipeRatings(): HasMany
    {
        return $this->hasMany(RecipeRating::class);
    }

    /**
     * @return HasMany<RecipeComment, $this>
     */
    public function recipeComments(): HasMany
    {
        return $this->hasMany(RecipeComment::class);
    }
}
