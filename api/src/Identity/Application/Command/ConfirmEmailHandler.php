<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

use App\Identity\Domain\Exception\InvalidToken;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\Port\VerificationTokenRepository;
use App\Identity\Domain\TokenPurpose;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\EventPublisher;
use App\Shared\Domain\Clock;

final readonly class ConfirmEmailHandler implements CommandHandler
{
    public function __construct(
        private UserRepository $users,
        private VerificationTokenRepository $tokens,
        private EventPublisher $events,
        private Clock $clock,
    ) {
    }

    public function __invoke(ConfirmEmail $command): void
    {
        $token = $this->tokens->findByHash(hash('sha256', $command->token));
        $now = $this->clock->now();
        if (null === $token || TokenPurpose::EmailConfirmation !== $token->purpose() || !$token->isUsableAt($now)) {
            throw new InvalidToken();
        }

        // Fails for a blocked account before anything is consumed.
        $user = $this->users->get($token->userId());
        $user->confirmEmail($now);
        $token->consume($now);

        $this->tokens->save($token);
        $this->users->save($user);
        $this->events->publish(...$user->pullEvents());
    }
}
