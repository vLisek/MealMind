<?php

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
