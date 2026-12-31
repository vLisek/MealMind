<?php

use App\Http\Controllers\Admin\IngredientController as AdminIngredientController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\MeController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\IngredientController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RecipeCategoryController;
use App\Http\Controllers\RecipeController;
use App\Http\Controllers\RecipeImageController;
use App\Http\Controllers\RecipeImportController;
use App\Http\Controllers\RecipeTagController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\UnitController;
use App\Http\Middleware\AuthenticateJwt;
use App\Http\Middleware\AuthenticateJwtOptional;
use App\Http\Middleware\EnsureAuthCsrf;
use App\Http\Middleware\ThrottleAuthRequests;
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
// Protected (#24): Bearer JWT required, the owner is the authenticated user.
Route::post('/tasks', [TaskController::class, 'store'])
    ->middleware([
        AuthenticateJwt::class,
        ThrottleAuthRequests::class.':tasks-create',
    ]);

Route::get('/tasks/{task}', [TaskController::class, 'show'])
    ->middleware([
        AuthenticateJwt::class,
        ThrottleAuthRequests::class.':authenticated-api',
    ]);

// Authenticated user profile and dietary preferences (#30).
Route::get('/profile', [ProfileController::class, 'show'])
    ->middleware([
        AuthenticateJwt::class,
        ThrottleAuthRequests::class.':authenticated-api',
    ]);

Route::patch('/profile', [ProfileController::class, 'update'])
    ->middleware([
        AuthenticateJwt::class,
        ThrottleAuthRequests::class.':authenticated-api',
    ]);

// Recipe image delivery (#47): public recipes are accessible to guests, while
// private recipes require owner authentication (404 otherwise).
Route::get('/recipes/{recipe}/image', [RecipeImageController::class, 'show'])
    ->where('recipe', '[1-9][0-9]{0,17}')
    ->middleware([
        AuthenticateJwtOptional::class,
        ThrottleAuthRequests::class.':recipe-image',
    ]);

// Public recipe catalog and shared read endpoints (#50). Guests can browse
// public resources without a token; sending an invalid Bearer token always
// returns 401 rather than silently falling back to anonymous mode.
// Static `/recipes/public*` routes are declared before `/recipes/{recipe}`.
Route::middleware([
    AuthenticateJwtOptional::class,
    ThrottleAuthRequests::class.':public-catalog',
])->group(function () {
    Route::get('/recipe-categories', [RecipeCategoryController::class, 'index']);
    Route::get('/recipes/public', [RecipeController::class, 'publicIndex']);
    Route::get('/recipes/public/tags', [RecipeTagController::class, 'publicIndex']);

    Route::get('/recipes/{recipe}', [RecipeController::class, 'show'])
        ->where('recipe', '[1-9][0-9]{0,17}');
    Route::get('/recipes/{recipe}/scaled', [RecipeController::class, 'scaled'])
        ->where('recipe', '[1-9][0-9]{0,17}');
    Route::get('/recipes/{recipe}/nutrition', [RecipeController::class, 'nutrition'])
        ->where('recipe', '[1-9][0-9]{0,17}');
    Route::get('/recipes/{recipe}/dietary-classification', [RecipeController::class, 'dietaryClassification'])
        ->where('recipe', '[1-9][0-9]{0,17}');
});

// Central ingredient catalog (#45), protected dictionaries, cookbook CRUD (#47)
// and personalized dietary compatibility (#49). The digit limit keeps any other
// value a plain 404 instead of an invalid bigint query.
Route::middleware([
    AuthenticateJwt::class,
    ThrottleAuthRequests::class.':authenticated-api',
])->group(function () {
    Route::get('/ingredients', [IngredientController::class, 'index']);
    Route::get('/ingredients/{ingredient}', [IngredientController::class, 'show'])
        ->where('ingredient', '[1-9][0-9]{0,17}');

    Route::get('/units', [UnitController::class, 'index']);
    Route::get('/recipe-tags', [RecipeTagController::class, 'index']);

    Route::get('/recipes', [RecipeController::class, 'index']);
    Route::post('/recipes', [RecipeController::class, 'store']);
    Route::patch('/recipes/{recipe}', [RecipeController::class, 'update'])
        ->where('recipe', '[1-9][0-9]{0,17}');
    Route::delete('/recipes/{recipe}', [RecipeController::class, 'destroy'])
        ->where('recipe', '[1-9][0-9]{0,17}');
    Route::get('/recipes/{recipe}/compatibility', [RecipeController::class, 'compatibility'])
        ->where('recipe', '[1-9][0-9]{0,17}');
    Route::post('/recipes/{recipe}/image', [RecipeImageController::class, 'store'])
        ->where('recipe', '[1-9][0-9]{0,17}');
    Route::delete('/recipes/{recipe}/image', [RecipeImageController::class, 'destroy'])
        ->where('recipe', '[1-9][0-9]{0,17}');

    Route::get('/admin/ingredients', [AdminIngredientController::class, 'adminIndex']);
    Route::get('/admin/ingredients/{ingredient}', [AdminIngredientController::class, 'adminShow'])
        ->where('ingredient', '[1-9][0-9]{0,17}');
    Route::post('/admin/ingredients', [AdminIngredientController::class, 'store']);
    Route::patch('/admin/ingredients/{ingredient}', [AdminIngredientController::class, 'update'])
        ->where('ingredient', '[1-9][0-9]{0,17}');
    Route::delete('/admin/ingredients/{ingredient}', [AdminIngredientController::class, 'destroy'])
        ->where('ingredient', '[1-9][0-9]{0,17}');
});

// TheMealDB import (#52). Both routes have their own per-user budget.
Route::get('/themealdb/meals', [RecipeImportController::class, 'search'])
    ->middleware([
        AuthenticateJwt::class,
        ThrottleAuthRequests::class.':themealdb-search',
    ]);

Route::post('/recipe-imports', [RecipeImportController::class, 'store'])
    ->middleware([
        AuthenticateJwt::class,
        ThrottleAuthRequests::class.':recipe-imports',
    ]);

Route::prefix('auth')->group(function () {
    Route::post('/register', RegisterController::class)
        ->middleware(
            ThrottleAuthRequests::class.':auth-register'
        );

    Route::post('/login', LoginController::class)
        ->middleware([
            EnsureAuthCsrf::class,
            ThrottleAuthRequests::class.':auth-login',
        ]);

    Route::post('/refresh', [SessionController::class, 'refresh'])
        ->middleware([
            EnsureAuthCsrf::class,
            ThrottleAuthRequests::class.':auth-refresh',
        ]);

    Route::post('/logout', [SessionController::class, 'logout'])
        ->middleware([
            EnsureAuthCsrf::class,
            ThrottleAuthRequests::class.':auth-logout',
        ]);

    Route::post('/forgot-password', ForgotPasswordController::class)
        ->middleware(
            ThrottleAuthRequests::class.':auth-forgot-password'
        );

    Route::post('/reset-password', ResetPasswordController::class)
        ->middleware(
            ThrottleAuthRequests::class.':auth-reset-password'
        );

    // TOTP (#26). Management operations share one per-user limit.
    Route::post('/2fa/setup', [TwoFactorController::class, 'setup'])
        ->middleware([
            AuthenticateJwt::class,
            ThrottleAuthRequests::class.':auth-2fa-manage',
        ]);

    Route::post('/2fa/confirm', [TwoFactorController::class, 'confirm'])
        ->middleware([
            AuthenticateJwt::class,
            ThrottleAuthRequests::class.':auth-2fa-manage',
        ]);

    Route::delete('/2fa', [TwoFactorController::class, 'disable'])
        ->middleware([
            AuthenticateJwt::class,
            ThrottleAuthRequests::class.':auth-2fa-manage',
        ]);

    Route::post('/2fa/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])
        ->middleware([
            AuthenticateJwt::class,
            ThrottleAuthRequests::class.':auth-2fa-manage',
        ]);

    // Second login step: issues the refresh cookie, so CSRF is checked
    // before the rate limiter (see bootstrap/app.php).
    Route::post('/2fa/verify', [TwoFactorController::class, 'verify'])
        ->middleware([
            EnsureAuthCsrf::class,
            ThrottleAuthRequests::class.':auth-2fa-verify',
        ]);

    Route::get('/me', MeController::class)
        ->middleware([
            AuthenticateJwt::class,
            ThrottleAuthRequests::class.':authenticated-api',
        ]);
});
