<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

use App\Identity\Domain\Exception\InvalidToken;
use App\Identity\Domain\Exception\UserNotFound;
use App\Identity\Domain\PlainPassword;
use App\Identity\Domain\Port\PasswordHasher;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\Port\VerificationTokenRepository;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\UserStatus;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\EventPublisher;
use App\Shared\Application\TransactionalSession;
use App\Shared\Domain\Clock;

final readonly class ResetPasswordHandler implements CommandHandler
{
    public function __construct(
        private UserRepository $users,
        private VerificationTokenRepository $tokens,
        private PasswordHasher $passwordHasher,
        private EventPublisher $events,
        private Clock $clock,
        private TransactionalSession $transaction,
    ) {
    }

    public function __invoke(ResetPassword $command): void
    {
        $token = $this->tokens->findByHash(hash('sha256', $command->token));
        $now = $this->clock->now();
        if (null === $token || TokenPurpose::PasswordReset !== $token->purpose() || !$token->isUsableAt($now)) {
            throw new InvalidToken();
        }

        $password = PlainPassword::fromString($command->newPassword);

        try {
            $user = $this->users->get($token->userId());
        } catch (UserNotFound) {
            throw new InvalidToken();
        }

        // A blocked account is told nothing about its status: the token is simply invalid.
        if (UserStatus::Blocked === $user->status()) {
            throw new InvalidToken();
        }

        // Slow hashing stays out of the transaction.
        $hash = $this->passwordHasher->hash($password);

        // Single use, atomically: a concurrent request that consumed the token first wins. Consumed in the same
        // transaction as the user is saved: if the save fails, the link stays usable.
        $this->transaction->transactional(function () use ($token, $user, $hash, $now): void {
            if (!$this->tokens->consume($token, $now)) {
                throw new InvalidToken();
            }

            $user->changePassword($hash, $now);
            // Resetting through the e-mail link proves ownership of the address.
            $user->confirmEmail($now);

            $this->users->save($user);
            $this->tokens->removeForUser($user->id(), TokenPurpose::PasswordReset, except: $token->id());
        });
        $this->events->publish(...$user->pullEvents());
    }
}
