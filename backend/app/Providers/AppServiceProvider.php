<?php

namespace App\Providers;

use App\Exceptions\Auth\InvalidAccessToken;
use App\Models\User;
use App\Services\Auth\AuthRateLimits;
use App\Services\Auth\AuthSessionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        AuthRateLimits::register();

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
                        $headers[0],
                        $matches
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
