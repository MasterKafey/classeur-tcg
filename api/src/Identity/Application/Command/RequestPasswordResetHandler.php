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

final readonly class RequestPasswordResetHandler implements CommandHandler
{
    public function __construct(
        private UserRepository $users,
        private VerificationTokenRepository $tokens,
        private TokenGenerator $tokenGenerator,
        private IdentityMailer $mailer,
        private Clock $clock,
    ) {
    }

    public function __invoke(RequestPasswordReset $command): void
    {
        $user = $this->users->findByEmail(Email::fromString($command->email));

        // Generated and hashed for every request, known address or not, so the work done does not reveal
        // whether an account exists.
        $token = $this->tokenGenerator->generate();
        $hash = hash('sha256', $token);

        if (null === $user || UserStatus::Blocked === $user->status()) {
            return;
        }

        $this->tokens->removeForUser($user->id(), TokenPurpose::PasswordReset);
        $this->tokens->save(VerificationToken::issue(
            VerificationTokenId::generate(),
            $user->id(),
            TokenPurpose::PasswordReset,
            $hash,
            $this->clock->now(),
        ));

        $this->mailer->sendPasswordReset($user, $token);
    }
}
