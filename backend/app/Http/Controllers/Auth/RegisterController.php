<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\RegistrationService;
use Illuminate\Http\JsonResponse;

class RegisterController extends Controller
{
    public function __invoke(
        RegisterRequest $request,
        RegistrationService $registrationService
    ): JsonResponse {
        $user = $registrationService->register(
            $request->validated('name'),
            $request->validated('email'),
            $request->validated('password')
        );

        return response()->json([
            'data' => [
                'user' => (new UserResource($user))
                    ->resolve($request),
            ],
        ], 201)->header('Cache-Control', 'no-store');
    }
}
