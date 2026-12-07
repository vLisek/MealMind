<?php

namespace App\Services\Auth;

use DateTimeImmutable;
use LogicException;
use OTPHP\TOTP;
use ParagonIE\ConstantTime\Base32;
use Psr\Clock\ClockInterface;

/**
 * RFC 6238 TOTP (#26): SHA1, 6 digits, 30-second period.
 *
 * Codes are matched step by step (N-1, N, N+1) instead of using the
 * library's `verify()` leeway, which is expressed in seconds, must be
 * shorter than one period and does not report the matched time step.
 * The matched step is required for replay protection.
 */
class TotpService
{
    private readonly int $period;

    private readonly int $window;

    private readonly int $secretBytes;

    private readonly string $issuer;

    public function __construct()
    {
        $config = config('security.two_factor');

        if (
            ! is_array($config)
            || ($config['digits'] ?? null) !== 6
            || ($config['period_seconds'] ?? null) !== 30
            || ! is_int($config['window_steps'] ?? null)
            || $config['window_steps'] < 0
            || $config['window_steps'] > 1
            || ! is_int($config['secret_bytes'] ?? null)
            || $config['secret_bytes'] < 20
            || ! is_string($config['issuer'] ?? null)
            || $config['issuer'] === ''
            || str_contains($config['issuer'], ':')
        ) {
            throw new LogicException(
                'Invalid two-factor configuration.'
            );
        }

        $this->period = $config['period_seconds'];
        $this->window = $config['window_steps'];
        $this->secretBytes = $config['secret_bytes'];
        $this->issuer = $config['issuer'];
    }

    /**
     * A new Base32 secret (RFC 4648 alphabet, no padding).
     */
    public function generateSecret(): string
    {
        return Base32::encodeUpperUnpadded(
            random_bytes($this->secretBytes)
        );
    }

    /**
     * otpauth:// URI for authenticator apps. The QR code is rendered
     * locally by the client from this value.
     *
     * The label is display-only. otphp rejects a colon (literal or
     * %3A-encoded) in the account name when an issuer is set, and RFC 5321
     * allows one in e-mail addresses (quoted local part, IPv6 literal), so
     * it is replaced with "_".
     */
    public function provisioningUri(
        #[\SensitiveParameter] string $secret,
        string $accountName
    ): string {
        $totp = $this->totp($secret);
        $totp->setLabel(
            str_ireplace([':', '%3A'], '_', $accountName)
        );
        $totp->setIssuer($this->issuer);

        return $totp->getProvisioningUri();
    }

    public function currentStep(): int
    {
        return intdiv(now()->getTimestamp(), $this->period);
    }

    public function codeForStep(
        #[\SensitiveParameter] string $secret,
        int $step
    ): string {
        return $this->totp($secret)->at($step * $this->period);
    }

    /**
     * Return the time step the code was generated for, or null.
     *
     * Only steps within the tolerance window and strictly greater than
     * the last accepted step are considered, so a code accepted for step
     * N+1 also blocks every code from step N+1 and earlier.
     */
    public function matchStep(
        #[\SensitiveParameter] string $secret,
        #[\SensitiveParameter] string $code,
        ?int $lastUsedStep
    ): ?int {
        if (preg_match('/^\d{6}$/D', $code) !== 1) {
            return null;
        }

        $totp = $this->totp($secret);
        $current = $this->currentStep();
        $matched = null;

        for (
            $step = $current - $this->window;
            $step <= $current + $this->window;
            $step++
        ) {
            if ($step < 0) {
                continue;
            }

            if ($lastUsedStep !== null && $step <= $lastUsedStep) {
                continue;
            }

            // Compare every candidate to keep the timing independent of
            // which step matches; keep the highest matching step.
            if (hash_equals($totp->at($step * $this->period), $code)) {
                $matched = $step;
            }
        }

        return $matched;
    }

    private function totp(
        #[\SensitiveParameter] string $secret
    ): TOTP {
        $clock = new class implements ClockInterface
        {
            public function now(): DateTimeImmutable
            {
                return now('UTC')->toDateTimeImmutable();
            }
        };

        return TOTP::createFromSecret($secret, $clock);
    }
}
