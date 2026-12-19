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
     * Removes the tokens of a user, of every purpose when none is given, sparing the one identified by $except.
     */
    public function removeForUser(UserId $userId, ?TokenPurpose $purpose = null, ?VerificationTokenId $except = null): void;
}
