<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\Auth\InvalidResetToken;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Services\Auth\ResetPasswordService;
use Illuminate\Http\JsonResponse;

class ResetPasswordController extends Controller
{
    public function __invoke(
        ResetPasswordRequest $request,
        ResetPasswordService $service
    ): JsonResponse {
        try {
            $service->reset(
                $request->validated('email'),
                $request->validated('token'),
                $request->validated('password')
            );
        } catch (InvalidResetToken $exception) {
            return response()->json([
                'error' => [
                    'code' => $exception->errorCode,
                    'message' => $exception->getMessage(),
                ],
            ], 422)->header('Cache-Control', 'no-store');
        }

        return response()->json([
            'data' => [
                'success' => true,
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
