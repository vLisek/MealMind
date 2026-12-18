<?php

namespace App\Policies;

use App\Enums\RecipeOwnerType;
use App\Enums\RecipeVisibility;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Ownership and visibility rules for recipes (#47).
 *
 * - Private recipes of another user always return 404 (denyAsNotFound) so
 *   their existence is never disclosed — including to administrators.
 * - Public recipes (and system catalog recipes) are readable by anyone, while
 *   modification/deletion by a non-owner returns 403 forbidden.
 */
class RecipePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(?User $user, Recipe $recipe): Response
    {
        if ($recipe->visibility === RecipeVisibility::Public) {
            return Response::allow();
        }

        if ($user !== null && $this->isOwner($user, $recipe)) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Recipe $recipe): Response
    {
        if ($this->isOwner($user, $recipe)) {
            return Response::allow();
        }

        if ($recipe->visibility === RecipeVisibility::Private) {
            return Response::denyAsNotFound();
        }

        return Response::deny('You are not allowed to modify this recipe.');
    }

    public function delete(User $user, Recipe $recipe): Response
    {
        return $this->update($user, $recipe);
    }

    public function manageImage(User $user, Recipe $recipe): Response
    {
        return $this->update($user, $recipe);
    }

    private function isOwner(User $user, Recipe $recipe): bool
    {
        return $recipe->owner_type === RecipeOwnerType::User
            && $recipe->user_id === $user->id;
    }
}
