<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

use App\Identity\Application\Exception\InvalidCredentials;
use App\Identity\Domain\AdminGuard;
use App\Identity\Domain\Port\PasswordHasher;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\Port\VerificationTokenRepository;
use App\Identity\Domain\UserId;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\EventPublisher;
use App\Shared\Application\TransactionalSession;
use App\Shared\Domain\Clock;

final readonly class DeleteAccountHandler implements CommandHandler
{
    public function __construct(
        private UserRepository $users,
        private VerificationTokenRepository $tokens,
        private AdminGuard $adminGuard,
        private PasswordHasher $passwordHasher,
        private EventPublisher $events,
        private Clock $clock,
        private TransactionalSession $transaction,
    ) {
    }

    public function __invoke(DeleteAccount $command): void
    {
        // Slow hashing stays out of the transaction: the lock below is global to every administration change.
        $user = $this->users->get(UserId::fromString($command->userId));
        if (!$this->passwordHasher->verify($user->passwordHash(), $command->currentPassword)) {
            throw new InvalidCredentials();
        }

        // The admin check and the removal are one atomic step, so that two concurrent deletions cannot leave no administrator.
        $events = $this->transaction->transactional(function () use ($command): array {
            // Read again under the lock: the instance loaded above may be stale.
            $user = $this->users->getFresh(UserId::fromString($command->userId));

            $this->adminGuard->assertCanLoseAdmin($user);

            // No foreign key links the tokens to their user: they are removed with it, in the same transaction.
            $this->tokens->removeForUser($user->id());
            $this->users->remove($user);
            $user->markDeleted($this->clock->now());

            return $user->pullEvents();
        }, SetAdminRoleHandler::LOCK);

        $this->events->publish(...$events);
    }
}
