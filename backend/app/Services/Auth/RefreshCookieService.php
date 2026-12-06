<?php

namespace App\Services\Auth;

use App\Models\AuthSession;
use Symfony\Component\HttpFoundation\Cookie;

class RefreshCookieService
{
    public function create(
        #[\SensitiveParameter] string $refreshToken,
        AuthSession $session
    ): Cookie {
        return $this->makeCookie(
            $refreshToken,
            $session->expires_at->getTimestamp()
        );
    }

    public function clear(): Cookie
    {
        return $this->makeCookie('', 1);
    }

    private function makeCookie(
        #[\SensitiveParameter] string $value,
        int $expiresAt
    ): Cookie {
        return new Cookie(
            name: config('security.cookie.name'),
            value: $value,
            expire: $expiresAt,
            path: config('security.cookie.path'),
            domain: null,
            secure: ! app()->environment('local', 'testing'),
            httpOnly: true,
            raw: false,
            sameSite: Cookie::SAMESITE_LAX
        );
    }
}
