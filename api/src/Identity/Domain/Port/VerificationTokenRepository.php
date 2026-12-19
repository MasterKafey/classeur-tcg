<?php

declare(strict_types=1);

namespace App\Identity\Domain\Port;

use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\UserId;
use App\Identity\Domain\VerificationToken;

interface VerificationTokenRepository
{
    public function save(VerificationToken $token): void;

    public function findByHash(string $hash): ?VerificationToken;

    /**
     * Removes the tokens of a user, of every purpose when none is given.
     */
    public function removeForUser(UserId $userId, ?TokenPurpose $purpose = null): void;
}
