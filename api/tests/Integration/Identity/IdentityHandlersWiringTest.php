<?php

declare(strict_types=1);

namespace App\Tests\Integration\Identity;

use App\Identity\Application\Command\ConfirmEmail;
use App\Identity\Application\Command\RegisterUser;
use App\Identity\Application\Command\ResendConfirmation;
use App\Identity\Domain\Email;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\UserStatus;
use App\Shared\Application\CommandBus;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Mime\Email as MimeEmail;

/**
 * Proves that the Identity handlers are registered on command.bus and wired to the real adapters.
 */
final class IdentityHandlersWiringTest extends KernelTestCase
{
    use MailerAssertionsTrait;

    private function tokenSentBy(int $index): string
    {
        $email = self::getMailerMessage($index);
        self::assertInstanceOf(MimeEmail::class, $email);
        self::assertSame(1, preg_match('#confirmer-email\?token=([A-Za-z0-9_-]{43})#', (string) $email->getTextBody(), $matches));

        return $matches[1];
    }

    public function test_register_resend_and_confirm_are_handled_through_the_command_bus(): void
    {
        $bus = self::getContainer()->get(CommandBus::class);
        $users = self::getContainer()->get(UserRepository::class);
        $email = Email::fromString('jean@exemple.fr');

        $bus->dispatch(new RegisterUser('Jean@Exemple.fr', 'Jean', 'motdepasse-long'));

        $user = $users->findByEmail($email);
        self::assertNotNull($user);
        self::assertSame(UserStatus::Pending, $user->status());
        self::assertQueuedEmailCount(1);
        $firstToken = $this->tokenSentBy(0);

        $bus->dispatch(new ResendConfirmation('jean@exemple.fr'));

        self::assertQueuedEmailCount(2);
        $secondToken = $this->tokenSentBy(1);
        self::assertNotSame($firstToken, $secondToken);

        $bus->dispatch(new ConfirmEmail($secondToken));

        $confirmed = $users->findByEmail($email);
        self::assertNotNull($confirmed);
        self::assertSame(UserStatus::Active, $confirmed->status());
    }
}
