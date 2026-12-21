<?php

declare(strict_types=1);

namespace App\Identity\Domain\Port;

use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\UserId;
use App\Identity\Domain\VerificationToken;
use App\Identity\Domain\VerificationTokenId;

interface VerificationTokenRepository
{
    public function save(VerificationToken $token): void;

    public function findByHash(string $hash): ?VerificationToken;

    /**
     * Atomically marks the token consumed (single use, even under concurrent requests).
     *
     * @return bool false when the token had already been consumed, by anyone, before this call
     */
    public function consume(VerificationToken $token, \DateTimeImmutable $now): bool;

    /**
     * Removes the tokens of a user, of every purpose when none is given, sparing the one identified by $except.
     */
    public function removeForUser(UserId $userId, ?TokenPurpose $purpose = null, ?VerificationTokenId $except = null): void;

    /**
     * Removes the tokens that expired strictly before $limit, consumed or not.
     *
     * @return int how many were removed
     */
    public function removeExpiredBefore(\DateTimeImmutable $limit): int;
}
