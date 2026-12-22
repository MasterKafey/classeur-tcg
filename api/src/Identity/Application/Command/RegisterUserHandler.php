<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

use App\Identity\Domain\CardLanguage;
use App\Identity\Domain\DisplayName;
use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\EmailAlreadyUsed;
use App\Identity\Domain\PlainPassword;
use App\Identity\Domain\Port\IdentityMailer;
use App\Identity\Domain\Port\PasswordHasher;
use App\Identity\Domain\Port\TokenGenerator;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\Port\VerificationTokenRepository;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Identity\Domain\VerificationToken;
use App\Identity\Domain\VerificationTokenId;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\EventPublisher;
use App\Shared\Domain\Clock;

final readonly class RegisterUserHandler implements CommandHandler
{
    public function __construct(
        private UserRepository $users,
        private VerificationTokenRepository $tokens,
        private PasswordHasher $passwordHasher,
        private TokenGenerator $tokenGenerator,
        private IdentityMailer $mailer,
        private EventPublisher $events,
        private Clock $clock,
    ) {
    }

    public function __invoke(RegisterUser $command): void
    {
        $email = Email::fromString($command->email);
        $displayName = DisplayName::fromString($command->displayName);
        $password = PlainPassword::fromString($command->password);
        $cardLanguage = CardLanguage::fromString($command->cardLanguage);

        $existing = $this->users->findByEmail($email);
        if (null !== $existing) {
            // Same cost as the new-user branch, so response time does not reveal whether the email is known.
            $this->passwordHasher->hash($password);
            $this->mailer->sendAlreadyRegistered($existing);

            return;
        }

        $now = $this->clock->now();
        $user = User::register(
            UserId::generate(),
            $email,
            $displayName,
            $this->passwordHasher->hash($password),
            $cardLanguage,
            $now,
        );

        try {
            $this->users->save($user);
        } catch (EmailAlreadyUsed $conflict) {
            // A concurrent registration took the address after our lookup: same outcome as above.
            $existing = $this->users->findByEmail($email) ?? throw $conflict;
            $this->mailer->sendAlreadyRegistered($existing);

            return;
        }

        $token = $this->tokenGenerator->generate();
        $this->tokens->save(VerificationToken::issue(
            VerificationTokenId::generate(),
            $user->id(),
            TokenPurpose::EmailConfirmation,
            hash('sha256', $token),
            $now,
        ));

        $this->mailer->sendEmailConfirmation($user, $token);
        $this->events->publish(...$user->pullEvents());
    }
}
