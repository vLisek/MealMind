<?php

namespace App\Policies;

use App\Models\Ingredient;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Access rules of the central ingredient catalog (#45): every authenticated
 * user may read it, only administrators may use the management endpoints.
 * There is deliberately no `before()` hook.
 */
class IngredientPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    /** Inactive products stay readable by ID, so existing recipes keep working. */
    public function view(User $user, Ingredient $ingredient): bool
    {
        return true;
    }

    public function viewAnyAsAdmin(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function viewAsAdmin(User $user, Ingredient $ingredient): bool
    {
        return $this->isAdmin($user);
    }

    public function create(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function update(User $user, Ingredient $ingredient): bool
    {
        return $this->isAdmin($user);
    }

    public function delete(User $user, Ingredient $ingredient): bool
    {
        return $this->isAdmin($user);
    }

    private function isAdmin(User $user): bool
    {
        return Gate::forUser($user)->allows('access-admin');
    }
}
