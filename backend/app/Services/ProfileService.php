<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Support\Facades\DB;

class ProfileService
{
    public function getProfile(User $user): UserProfile
    {
        $profile = $user->profile;

        if ($profile !== null) {
            return $profile;
        }

        return $user->profile()->createOrFirst([]);
    }

    /**
     * Applies a validated partial update to the user's name and/or profile inside a single transaction.
     *
     * @param  array<string, mixed>  $patch
     * @return array{user: User, profile: UserProfile}
     */
    public function update(User $user, array $patch): array
    {
        if ($patch === []) {
            return [
                'user' => $user,
                'profile' => $this->getProfile($user),
            ];
        }

        return DB::transaction(function () use ($user, $patch): array {
            $profile = $this->getProfile($user);

            if (array_key_exists('name', $patch)) {
                $user->name = $patch['name'];
                $user->save();
            }

            $profilePatch = $patch;
            unset($profilePatch['name']);

            if ($profilePatch !== []) {
                $profile->fill($profilePatch);
                $profile->save();
            }

            return [
                'user' => $user->refresh(),
                'profile' => $profile->refresh(),
            ];
        });
    }
}
