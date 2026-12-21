<?php

declare(strict_types=1);

namespace App\Tests\Identity\InMemory;

use App\Identity\Domain\Port\VerificationTokenRepository;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\UserId;
use App\Identity\Domain\VerificationToken;
use App\Identity\Domain\VerificationTokenId;

/**
 * A rival request consumes the token between the lookup and our own consumption.
 */
final readonly class LosingRaceTokenRepository implements VerificationTokenRepository
{
    public function __construct(private VerificationTokenRepository $inner)
    {
    }

    public function save(VerificationToken $token): void
    {
        $this->inner->save($token);
    }

    public function findByHash(string $hash): ?VerificationToken
    {
        return $this->inner->findByHash($hash);
    }

    public function consume(VerificationToken $token, \DateTimeImmutable $now): bool
    {
        $this->inner->consume($token, $now);

        return $this->inner->consume($token, $now);
    }

    public function removeForUser(UserId $userId, ?TokenPurpose $purpose = null, ?VerificationTokenId $except = null): void
    {
        $this->inner->removeForUser($userId, $purpose, $except);
    }

    public function removeExpiredBefore(\DateTimeImmutable $limit): int
    {
        return $this->inner->removeExpiredBefore($limit);
    }
}
