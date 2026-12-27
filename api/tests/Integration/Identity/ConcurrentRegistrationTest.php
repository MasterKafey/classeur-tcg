<?php

declare(strict_types=1);

namespace App\Tests\Integration\Identity;

use App\Identity\Application\Command\RegisterUser;
use App\Identity\Application\Command\RegisterUserHandler;
use App\Identity\Domain\CardLanguage;
use App\Identity\Domain\DisplayName;
use App\Identity\Domain\Email;
use App\Identity\Domain\Handle;
use App\Identity\Domain\HashedPassword;
use App\Identity\Domain\Port\IdentityMailer;
use App\Identity\Domain\Port\PasswordHasher;
use App\Identity\Domain\Port\TokenGenerator;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\Port\VerificationTokenRepository;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Shared\Application\EventPublisher;
use App\Shared\Domain\Clock;
use App\Tests\Identity\InMemory\HandleRacingUserRepository;
use App\Tests\Identity\InMemory\RacingUserRepository;
use App\Tests\Identity\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Mime\Email as MimeEmail;

final class ConcurrentRegistrationTest extends KernelTestCase
{
    use MailerAssertionsTrait;

    public function test_unique_violation_is_treated_as_already_registered(): void
    {
        $container = self::getContainer();
        $realUsers = $container->get(UserRepository::class);

        // Another request registers the same address between our lookup and our insert.
        $competitor = User::register(
            UserId::generate(),
            Email::fromString('jean@exemple.fr'),
            DisplayName::fromString('Concurrent'),
            UserFactory::uniqueHandle(),
            HashedPassword::fromString('hash'),
            CardLanguage::French,
            new \DateTimeImmutable('2026-01-01 10:00:00+00:00'),
        );
        $handler = new RegisterUserHandler(
            new RacingUserRepository($realUsers, $competitor),
            $container->get(VerificationTokenRepository::class),
            $container->get(PasswordHasher::class),
            $container->get(TokenGenerator::class),
            $container->get(IdentityMailer::class),
            $container->get(EventPublisher::class),
            $container->get(Clock::class),
        );

        $handler(new RegisterUser('jean@exemple.fr', 'Jean', 'motdepasse-long'));

        $registry = $container->get('doctrine');
        $connection = $registry->getConnection();
        self::assertInstanceOf(Connection::class, $connection);
        self::assertSame(1, $connection->fetchOne('SELECT COUNT(*) FROM identity_user'));
        self::assertSame(0, $connection->fetchOne('SELECT COUNT(*) FROM identity_verification_token'));
        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(MimeEmail::class, $email);
        self::assertEmailAddressContains($email, 'To', 'jean@exemple.fr');
        self::assertEmailHeaderSame($email, 'Subject', 'Tu as déjà un compte Classeur');
    }

    public function test_a_handle_taken_between_lookup_and_insert_gives_the_next_one(): void
    {
        $container = self::getContainer();
        $realUsers = $container->get(UserRepository::class);

        // Another request registers someone with the same handle between our lookup and our insert.
        $competitor = User::register(
            UserId::generate(),
            Email::fromString('autre@exemple.fr'),
            DisplayName::fromString('Jean'),
            Handle::fromString('jean'),
            HashedPassword::fromString('hash'),
            CardLanguage::French,
            new \DateTimeImmutable('2026-01-01 10:00:00+00:00'),
        );
        $handler = new RegisterUserHandler(
            new HandleRacingUserRepository($realUsers, $competitor),
            $container->get(VerificationTokenRepository::class),
            $container->get(PasswordHasher::class),
            $container->get(TokenGenerator::class),
            $container->get(IdentityMailer::class),
            $container->get(EventPublisher::class),
            $container->get(Clock::class),
        );

        $handler(new RegisterUser('jean@exemple.fr', 'Jean', 'motdepasse-long'));

        $connection = $container->get('doctrine')->getConnection();
        self::assertInstanceOf(Connection::class, $connection);
        self::assertSame(
            [['email' => 'autre@exemple.fr', 'handle' => 'jean'], ['email' => 'jean@exemple.fr', 'handle' => 'jean-2']],
            $connection->fetchAllAssociative('SELECT email, handle FROM identity_user ORDER BY email'),
        );
        self::assertSame(1, $connection->fetchOne('SELECT COUNT(*) FROM identity_verification_token'));
        self::assertQueuedEmailCount(1);
    }
}
