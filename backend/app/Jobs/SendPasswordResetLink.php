<?php

namespace App\Jobs;

use App\Services\Auth\ForgotPasswordService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

#[Tries(1)]
#[Timeout(30)]
class SendPasswordResetLink implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $email
    ) {}

    public function handle(ForgotPasswordService $service): void
    {
        try {
            $service->sendLink($this->email);
        } catch (Throwable $exception) {
            Log::warning('Password reset delivery failed.', [
                'exception_type' => $exception::class,
            ]);

            throw new RuntimeException(
                'Password reset delivery failed.'
            );
        }
    }
}
