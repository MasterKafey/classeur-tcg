<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\PasswordHasher\Exception\ExceptionInterface as PasswordHasherException;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;

/**
 * Loads the user before CheckCredentialsListener (priority 0) does. When the account does not exist the
 * presented password is hashed anyway, so an unknown e-mail costs the same time as a wrong password.
 * Registered on the firewall dispatcher: events bubbled to the global dispatcher come too late.
 */
#[AsEventListener(event: CheckPassportEvent::class, priority: 16, dispatcher: 'security.event_dispatcher.main')]
final readonly class EqualizeUnknownUserTimingListener
{
    public function __construct(private PasswordHasherFactoryInterface $hasherFactory)
    {
    }

    public function __invoke(CheckPassportEvent $event): void
    {
        $passport = $event->getPassport();
        $credentials = $passport->getBadge(PasswordCredentials::class);
        if (!$credentials instanceof PasswordCredentials || $credentials->isResolved()) {
            return;
        }

        try {
            $passport->getUser();
        } catch (UserNotFoundException $notFound) {
            try {
                $this->hasherFactory->getPasswordHasher(PasswordAuthenticatedUserInterface::class)->hash($credentials->getPassword());
            } catch (PasswordHasherException) {
                // Oversized password: nothing to hash, the answer is the same 401.
            }

            throw $notFound;
        }
    }
}
