<?php

namespace App\Services\Auth;

use App\Exceptions\Auth\InvalidAccessToken;
use App\Models\AuthSession;
use DateTimeImmutable;
use Illuminate\Support\Str;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Hmac\Sha256;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\UnencryptedToken;
use Lcobucci\JWT\Validation\Constraint\IssuedBy;
use Lcobucci\JWT\Validation\Constraint\PermittedFor;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Lcobucci\JWT\Validation\Constraint\StrictValidAt;
use LogicException;
use Psr\Clock\ClockInterface;
use Throwable;

class JwtService
{
    private readonly Configuration $configuration;

    private readonly int $accessTtl;

    public function __construct()
    {
        $secret = config('security.jwt.secret');
        $ttl = config('security.jwt.access_ttl_seconds');

        if (
            ! is_string($secret)
            || preg_match('/^[a-f0-9]{64}$/D', $secret) !== 1
        ) {
            throw new LogicException(
                'Invalid JWT signing key configuration.'
            );
        }

        if (! is_int($ttl) || $ttl < 1 || $ttl > 900) {
            throw new LogicException(
                'Invalid JWT access token TTL configuration.'
            );
        }

        if (config('security.jwt.algorithm') !== 'HS256') {
            throw new LogicException(
                'Unsupported JWT signing algorithm.'
            );
        }

        $this->accessTtl = $ttl;

        $this->configuration = Configuration::forSymmetricSigner(
            new Sha256,
            InMemory::plainText(hex2bin($secret))
        );
    }

    /**
     * @return array{access_token: string, expires_in: int}
     */
    public function issue(AuthSession $session): array
    {
        $now = now('UTC')->toImmutable()->startOfSecond();

        if ($session->isRevoked() || $session->expires_at <= $now) {
            throw new LogicException(
                'Cannot issue a token for an inactive session.'
            );
        }

        $expiresAt = min(
            $now->addSeconds($this->accessTtl),
            $session->expires_at
        );

        $token = $this->configuration->builder()
            ->withHeader('typ', config('security.jwt.type'))
            ->issuedBy(config('security.jwt.issuer'))
            ->permittedFor(config('security.jwt.audience'))
            ->relatedTo((string) $session->user_id)
            ->identifiedBy((string) Str::uuid())
            ->withClaim('sid', $session->id)
            ->issuedAt($now)
            ->canOnlyBeUsedAfter($now)
            ->expiresAt($expiresAt)
            ->getToken(
                $this->configuration->signer(),
                $this->configuration->signingKey()
            );

        return [
            'access_token' => $token->toString(),
            'expires_in' => $expiresAt->getTimestamp()
                - $now->getTimestamp(),
        ];
    }

    /**
     * @return array{
     *     user_id: int,
     *     session_id: string,
     *     token_id: string,
     *     issued_at: DateTimeImmutable,
     *     expires_at: DateTimeImmutable
     * }
     */
    public function validate(
        #[\SensitiveParameter] string $rawToken
    ): array {
        if ($rawToken === '' || strlen($rawToken) > 4096) {
            throw new InvalidAccessToken;
        }

        try {
            $token = $this->configuration->parser()->parse($rawToken);
        } catch (Throwable) {
            throw new InvalidAccessToken;
        }

        if (! $token instanceof UnencryptedToken) {
            throw new InvalidAccessToken;
        }

        if (
            $token->headers()->get('typ')
                !== config('security.jwt.type')
        ) {
            throw new InvalidAccessToken;
        }

        $validator = $this->configuration->validator();

        $isAuthentic = $validator->validate(
            $token,
            new SignedWith(
                $this->configuration->signer(),
                $this->configuration->verificationKey()
            ),
            new IssuedBy(config('security.jwt.issuer')),
            new PermittedFor(config('security.jwt.audience'))
        );

        if (! $isAuthentic) {
            throw new InvalidAccessToken;
        }

        $claims = $token->claims();

        $subject = $claims->get('sub');
        $sessionId = $claims->get('sid');
        $tokenId = $claims->get('jti');

        $issuedAt = $claims->get('iat');
        $notBefore = $claims->get('nbf');
        $expiresAt = $claims->get('exp');

        if (
            ! is_string($subject)
            || preg_match('/^[1-9][0-9]*$/D', $subject) !== 1
            || filter_var(
                $subject,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            ) === false
            || ! is_string($sessionId)
            || ! Str::isUuid($sessionId)
            || ! is_string($tokenId)
            || ! Str::isUuid($tokenId)
            || ! $issuedAt instanceof DateTimeImmutable
            || ! $notBefore instanceof DateTimeImmutable
            || ! $expiresAt instanceof DateTimeImmutable
        ) {
            throw new InvalidAccessToken;
        }

        if (
            $notBefore < $issuedAt
            || $expiresAt <= $notBefore
            || $expiresAt->getTimestamp()
                - $issuedAt->getTimestamp() > 900
        ) {
            throw new InvalidAccessToken;
        }

        $now = now('UTC')->toImmutable();

        if ($expiresAt <= $now) {
            throw new InvalidAccessToken('token_expired');
        }

        $clock = new class($now) implements ClockInterface
        {
            public function __construct(
                private readonly DateTimeImmutable $currentTime
            ) {}

            public function now(): DateTimeImmutable
            {
                return $this->currentTime;
            }
        };

        if (! $validator->validate($token, new StrictValidAt($clock))) {
            throw new InvalidAccessToken;
        }

        return [
            'user_id' => (int) $subject,
            'session_id' => $sessionId,
            'token_id' => $tokenId,
            'issued_at' => $issuedAt,
            'expires_at' => $expiresAt,
        ];
    }
}
