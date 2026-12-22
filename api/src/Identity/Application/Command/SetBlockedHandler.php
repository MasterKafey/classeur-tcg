<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

use App\Identity\Domain\AdminGuard;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\UserId;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\TransactionalSession;

final readonly class SetBlockedHandler implements CommandHandler
{
    public function __construct(
        private UserRepository $users,
        private AdminGuard $adminGuard,
        private TransactionalSession $transaction,
    ) {
    }

    public function __invoke(SetBlocked $command): void
    {
        $this->transaction->transactional(function () use ($command): void {
            // Read again under the lock: instances loaded earlier in the request may be stale.
            $user = $this->users->getFresh(UserId::fromString($command->userId));
            if ($command->blocked) {
                $this->adminGuard->assertCanBlock($this->users->getFresh(UserId::fromString($command->actorId)), $user);
                $user->block();
            } else {
                $user->unblock();
            }

            $this->users->save($user);
        }, SetAdminRoleHandler::LOCK);
    }
}
