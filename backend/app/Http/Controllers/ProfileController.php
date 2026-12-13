<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserProfileResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __construct(
        private readonly ProfileService $profileService,
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $profile = $this->profileService->getProfile($user);

        return response()
            ->json([
                'data' => [
                    'user' => (new UserResource($user))->resolve($request),
                    'profile' => (new UserProfileResource($profile))->resolve($request),
                ],
            ])
            ->header('Cache-Control', 'no-store');
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        ['user' => $updatedUser, 'profile' => $updatedProfile] = $this->profileService->update(
            $user,
            $request->validatedPatchData(),
        );

        return response()
            ->json([
                'data' => [
                    'user' => (new UserResource($updatedUser))->resolve($request),
                    'profile' => (new UserProfileResource($updatedProfile))->resolve($request),
                ],
            ])
            ->header('Cache-Control', 'no-store');
    }
}
