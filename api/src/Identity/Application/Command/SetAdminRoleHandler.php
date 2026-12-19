<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

use App\Identity\Domain\AdminGuard;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\UserId;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\TransactionalSession;

final readonly class SetAdminRoleHandler implements CommandHandler
{
    /**
     * Held by every operation that can reduce the number of active administrators.
     */
    public const LOCK = 'identity.admins';

    public function __construct(
        private UserRepository $users,
        private AdminGuard $adminGuard,
        private TransactionalSession $transaction,
    ) {
    }

    public function __invoke(SetAdminRole $command): void
    {
        $this->transaction->transactional(function () use ($command): void {
            // Read again under the lock: an instance loaded earlier in the request may be stale.
            $user = $this->users->getFresh(UserId::fromString($command->userId));
            if ($command->admin) {
                $user->grantAdmin();
            } else {
                $this->adminGuard->assertCanLoseAdmin($user);
                $user->revokeAdmin();
            }

            $this->users->save($user);
        }, self::LOCK);
    }
}
