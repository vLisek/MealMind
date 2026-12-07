<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Jobs\SendPasswordResetLink;
use Illuminate\Http\JsonResponse;

class ForgotPasswordController extends Controller
{
    public function __invoke(
        ForgotPasswordRequest $request
    ): JsonResponse {
        SendPasswordResetLink::dispatch(
            $request->validated('email')
        );

        return response()->json([
            'data' => [
                'success' => true,
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
