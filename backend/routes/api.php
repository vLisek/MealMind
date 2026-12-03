<?php

use App\Http\Controllers\TaskController;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
    ]);
});

// Demo endpoint used to verify frontend <-> backend communication (response
// envelope, CORS, error handling). No business logic.
Route::get('/status', function () {
    return response()->json([
        'data' => [
            'status' => 'ok',
        ],
    ]);
});

// Demo async task endpoints (#9): queue an echo task and poll its state.
Route::post('/tasks', [TaskController::class, 'store']);
Route::get('/tasks/{task}', [TaskController::class, 'show']);
