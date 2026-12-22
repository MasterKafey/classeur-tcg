<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

use App\Identity\Application\Exception\InvalidCredentials;
use App\Identity\Domain\PlainPassword;
use App\Identity\Domain\Port\PasswordHasher;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\Port\VerificationTokenRepository;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\UserId;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\EventPublisher;
use App\Shared\Domain\Clock;

final readonly class ChangePasswordHandler implements CommandHandler
{
    public function __construct(
        private UserRepository $users,
        private PasswordHasher $passwordHasher,
        private VerificationTokenRepository $tokens,
        private EventPublisher $events,
        private Clock $clock,
    ) {
    }

    public function __invoke(ChangePassword $command): void
    {
        $user = $this->users->get(UserId::fromString($command->userId));
        if (!$this->passwordHasher->verify($user->passwordHash(), $command->currentPassword)) {
            throw new InvalidCredentials();
        }

        $user->changePassword($this->passwordHasher->hash(PlainPassword::fromString($command->newPassword)), $this->clock->now());
        $this->users->save($user);
        // A reset link requested before the change must not be able to undo it.
        $this->tokens->removeForUser($user->id(), TokenPurpose::PasswordReset);
        $this->events->publish(...$user->pullEvents());
    }
}
