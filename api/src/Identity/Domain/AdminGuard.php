<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use App\Identity\Domain\Exception\CannotBlockSelf;
use App\Identity\Domain\Exception\LastAdmin;
use App\Identity\Domain\Port\UserRepository;

/**
 * Keeps at least one active administrator at all times.
 */
final readonly class AdminGuard
{
    public function __construct(private UserRepository $users)
    {
    }

    public function assertCanLoseAdmin(User $target): void
    {
        if ($target->isActiveAdmin() && $this->users->countActiveAdmins() <= 1) {
            throw new LastAdmin();
        }
    }

    public function assertCanBlock(User $actor, User $target): void
    {
        if ($actor->id()->equals($target->id())) {
            throw new CannotBlockSelf();
        }

        $this->assertCanLoseAdmin($target);
    }
}
