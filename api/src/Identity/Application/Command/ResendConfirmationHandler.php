<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

use App\Identity\Domain\Email;
use App\Identity\Domain\Port\IdentityMailer;
use App\Identity\Domain\Port\TokenGenerator;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\Port\VerificationTokenRepository;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\UserStatus;
use App\Identity\Domain\VerificationToken;
use App\Identity\Domain\VerificationTokenId;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

final readonly class ResendConfirmationHandler implements CommandHandler
{
    public function __construct(
        private UserRepository $users,
        private VerificationTokenRepository $tokens,
        private TokenGenerator $tokenGenerator,
        private IdentityMailer $mailer,
        private Clock $clock,
    ) {
    }

    public function __invoke(ResendConfirmation $command): void
    {
        $user = $this->users->findByEmail(Email::fromString($command->email));
        if (null === $user || UserStatus::Pending !== $user->status()) {
            return;
        }

        $this->tokens->removeForUser($user->id(), TokenPurpose::EmailConfirmation);

        $token = $this->tokenGenerator->generate();
        $this->tokens->save(VerificationToken::issue(
            VerificationTokenId::generate(),
            $user->id(),
            TokenPurpose::EmailConfirmation,
            hash('sha256', $token),
            $this->clock->now(),
        ));

        $this->mailer->sendEmailConfirmation($user, $token);
    }
}
