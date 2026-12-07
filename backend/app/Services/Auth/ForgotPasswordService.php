<?php

namespace App\Services\Auth;

use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use LogicException;

class ForgotPasswordService
{
    public function sendLink(string $email): void
    {
        $email = User::normalizeEmail($email);

        $delivery = DB::transaction(function () use ($email) {
            $user = User::query()
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            if ($user === null) {
                return null;
            }

            $broker = Password::broker('users');

            if ($broker->getRepository()->recentlyCreatedToken($user)) {
                return null;
            }

            return [
                'email' => $user->email,
                'token' => $broker->createToken($user),
            ];
        });

        if ($delivery === null) {
            return;
        }

        $url = $this->buildResetUrl(
            $delivery['email'],
            $delivery['token']
        );

        Mail::mailer($this->resolveMailer())
            ->to($delivery['email'])
            ->send(new PasswordResetMail($url));
    }

    private function buildResetUrl(
        string $email,
        #[\SensitiveParameter] string $token
    ): string {
        $origins = config('cors.allowed_origins', []);

        if (
            count($origins) !== 1
            || ! is_string($origins[0])
        ) {
            throw new LogicException(
                'A trusted frontend origin is required.'
            );
        }

        $origin = $origins[0];

        if (
            ! app()->environment('local', 'testing')
            && ! str_starts_with($origin, 'https://')
        ) {
            throw new LogicException(
                'Password reset requires an HTTPS frontend.'
            );
        }

        $path = config('security.password_reset.frontend_path');

        if ($path !== '/reset-password') {
            throw new LogicException(
                'Invalid password reset frontend path.'
            );
        }

        return $origin.$path.'#'.http_build_query(
            [
                'token' => $token,
                'email' => $email,
            ],
            '',
            '&',
            PHP_QUERY_RFC3986
        );
    }

    private function resolveMailer(): string
    {
        $mailer = config('mail.default');

        if (
            $mailer === 'smtp'
            && config('mail.mailers.smtp.transport') === 'smtp'
        ) {
            return $mailer;
        }

        if (
            app()->environment('testing')
            && $mailer === 'array'
        ) {
            return $mailer;
        }

        throw new LogicException(
            'Password reset requires a secure mail transport.'
        );
    }
}
