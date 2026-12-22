<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

use App\Identity\Domain\Exception\AccountBlocked;
use App\Identity\Domain\Exception\InvalidToken;
use App\Identity\Domain\Exception\UserNotFound;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\Port\VerificationTokenRepository;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\UserStatus;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\EventPublisher;
use App\Shared\Application\TransactionalSession;
use App\Shared\Domain\Clock;

final readonly class ConfirmEmailHandler implements CommandHandler
{
    public function __construct(
        private UserRepository $users,
        private VerificationTokenRepository $tokens,
        private EventPublisher $events,
        private Clock $clock,
        private TransactionalSession $transaction,
    ) {
    }

    public function __invoke(ConfirmEmail $command): void
    {
        $token = $this->tokens->findByHash(hash('sha256', $command->token));
        $now = $this->clock->now();
        if (null === $token || TokenPurpose::EmailConfirmation !== $token->purpose() || !$token->isUsableAt($now)) {
            throw new InvalidToken();
        }

        try {
            $user = $this->users->get($token->userId());
        } catch (UserNotFound) {
            throw new InvalidToken();
        }

        // Fails for a blocked account before anything is consumed or changed.
        if (UserStatus::Blocked === $user->status()) {
            throw new AccountBlocked();
        }

        // Single use, atomically: a concurrent request that consumed the token first wins. Consumed in the same
        // transaction as the user is saved: if the save fails, the link stays usable.
        $this->transaction->transactional(function () use ($token, $user, $now): void {
            if (!$this->tokens->consume($token, $now)) {
                throw new InvalidToken();
            }

            $user->confirmEmail($now);
            $this->users->save($user);
        });
        $this->events->publish(...$user->pullEvents());
    }
}
