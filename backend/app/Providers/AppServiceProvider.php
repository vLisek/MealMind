<?php

namespace App\Providers;

use App\Database\DietaryRollbackMigrator;
use App\Exceptions\Auth\InvalidAccessToken;
use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\TaskRun;
use App\Models\User;
use App\Policies\IngredientPolicy;
use App\Policies\RecipePolicy;
use App\Policies\TaskRunPolicy;
use App\Services\Auth\AuthRateLimits;
use App\Services\Auth\AuthSessionService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->extend('migrator', fn ($migrator, $app) => new DietaryRollbackMigrator(
            $migrator->getRepository(), $app['db'], $app['files'], $app['events'],
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        AuthRateLimits::register();

        RateLimiter::for('recipe-image', function (Request $request): Limit {
            $attempts = (int) config('security.rate_limits.authenticated.attempts', 60);
            $decay = (int) config('security.rate_limits.authenticated.decay_seconds', 60);
            $user = $request->user();
            $key = $user !== null ? 'user:'.$user->id : 'ip:'.$request->ip();

            return new Limit($key, $attempts, $decay);
        });

        RateLimiter::for('public-catalog', function (Request $request): Limit {
            $attempts = (int) config('security.rate_limits.authenticated.attempts', 60);
            $decay = (int) config('security.rate_limits.authenticated.decay_seconds', 60);
            $user = $request->user();
            $key = $user !== null ? 'user:'.$user->id : 'ip:'.$request->ip();

            return new Limit($key, $attempts, $decay);
        });

        // Authorization (#24). Policies are registered explicitly. There is
        // intentionally NO Gate::before(): administrators get no blanket
        // bypass, every administrative ability is a named Gate below.
        Gate::policy(TaskRun::class, TaskRunPolicy::class);
        Gate::policy(Ingredient::class, IngredientPolicy::class);
        Gate::policy(Recipe::class, RecipePolicy::class);

        Gate::define(
            'access-admin',
            fn (User $user): bool => $user->isAdmin()
        );

        Auth::viaRequest(
            'mealmind-jwt',
            function (Request $request): ?User {
                $headers = $request->headers->all('Authorization');

                if ($headers === []) {
                    return null;
                }

                if (
                    count($headers) !== 1
                    || preg_match(
                        '/\ABearer +([^ \t\r\n,]+)\z/i',
                        $headers[0], $matches
                    ) !== 1
                ) {
                    throw new InvalidAccessToken;
                }

                $authenticated = app(AuthSessionService::class)
                    ->authenticate($matches[1]);

                $request->attributes->set(
                    'mealmind.auth_session',
                    $authenticated['session']
                );

                return $authenticated['user'];
            }
        );
    }
}
