<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Command\RegisterUser;
use App\Identity\Application\Command\RegisterUserHandler;
use App\Identity\Domain\CardLanguage;
use App\Identity\Domain\DisplayName;
use App\Identity\Domain\Email;
use App\Identity\Domain\Event\UserRegistered;
use App\Identity\Domain\Exception\EmailAlreadyUsed;
use App\Identity\Domain\Exception\InvalidCardLanguage;
use App\Identity\Domain\Exception\InvalidDisplayName;
use App\Identity\Domain\Exception\InvalidEmail;
use App\Identity\Domain\Exception\InvalidPassword;
use App\Identity\Domain\Exception\UserNotFound;
use App\Identity\Domain\Handle;
use App\Identity\Domain\HashedPassword;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Identity\Domain\UserStatus;
use App\Tests\Identity\InMemory\FakePasswordHasher;
use App\Tests\Identity\InMemory\HandleConflictingUserRepository;
use App\Tests\Identity\InMemory\HandleRacingUserRepository;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use App\Tests\Identity\InMemory\InMemoryVerificationTokenRepository;
use App\Tests\Identity\InMemory\RacingUserRepository;
use App\Tests\Identity\InMemory\SequentialTokenGenerator;
use App\Tests\Identity\InMemory\SpyIdentityMailer;
use App\Tests\Identity\UserFactory;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\SpyEventPublisher;
use PHPUnit\Framework\TestCase;

final class RegisterUserHandlerTest extends TestCase
{
    private InMemoryUserRepository $users;
    private InMemoryVerificationTokenRepository $tokens;
    private SpyIdentityMailer $mailer;
    private SpyEventPublisher $events;
    private FrozenClock $clock;
    private FakePasswordHasher $hasher;
    private RegisterUserHandler $handler;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->tokens = new InMemoryVerificationTokenRepository();
        $this->mailer = new SpyIdentityMailer();
        $this->events = new SpyEventPublisher();
        $this->clock = new FrozenClock();
        $this->hasher = new FakePasswordHasher();
        $this->handler = new RegisterUserHandler(
            $this->users,
            $this->tokens,
            $this->hasher,
            new SequentialTokenGenerator(),
            $this->mailer,
            $this->events,
            $this->clock,
        );
    }

    public function test_register_creates_pending_user_and_sends_confirmation(): void
    {
        ($this->handler)(new RegisterUser(' Jean@Exemple.fr ', 'Jean', 'motdepasse-long', 'en'));

        $user = $this->users->findByEmail(Email::fromString('jean@exemple.fr'));
        self::assertNotNull($user);
        self::assertSame(UserStatus::Pending, $user->status());
        self::assertSame('Jean', $user->displayName()->toString());
        self::assertSame(CardLanguage::English, $user->cardLanguage());
        self::assertSame('hashed:motdepasse-long', $user->passwordHash()->toString());
        self::assertEquals($this->clock->now(), $user->createdAt());

        self::assertCount(1, $this->mailer->confirmations);
        self::assertSame($user, $this->mailer->confirmations[0]['user']);
        $sent = $this->mailer->confirmations[0]['token'];

        $stored = $this->tokens->all();
        self::assertCount(1, $stored);
        self::assertSame(hash('sha256', $sent), $stored[0]->hash());
        // Only the hash is stored: 64 lowercase hexadecimal characters (the column holds exactly 64), never the token.
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $stored[0]->hash());
        self::assertStringNotContainsString($sent, $stored[0]->hash());
        self::assertSame(TokenPurpose::EmailConfirmation, $stored[0]->purpose());
        self::assertTrue($stored[0]->userId()->equals($user->id()));
        self::assertEquals($this->clock->now()->modify('+48 hours'), $stored[0]->expiresAt());
    }

    public function test_register_derives_the_handle_from_the_display_name(): void
    {
        ($this->handler)(new RegisterUser('a@exemple.fr', 'Ça brûle !', 'motdepasse-long'));
        ($this->handler)(new RegisterUser('b@exemple.fr', '★★★', 'motdepasse-long'));

        self::assertSame('ca-brule', $this->handleOf('a@exemple.fr'));
        self::assertSame('collectionneur', $this->handleOf('b@exemple.fr'));
    }

    public function test_register_suffixes_a_handle_already_taken(): void
    {
        ($this->handler)(new RegisterUser('a@exemple.fr', 'Jean Dupont', 'motdepasse-long'));
        ($this->handler)(new RegisterUser('b@exemple.fr', 'Jean Dupont', 'motdepasse-long'));
        ($this->handler)(new RegisterUser('c@exemple.fr', 'jean dupont', 'motdepasse-long'));

        self::assertSame('jean-dupont', $this->handleOf('a@exemple.fr'));
        self::assertSame('jean-dupont-2', $this->handleOf('b@exemple.fr'));
        self::assertSame('jean-dupont-3', $this->handleOf('c@exemple.fr'));
    }

    public function test_register_losing_a_race_on_the_handle_takes_the_next_one(): void
    {
        $competitor = User::register(
            UserId::generate(),
            Email::fromString('autre@exemple.fr'),
            DisplayName::fromString('Jean'),
            Handle::fromString('jean'),
            HashedPassword::fromString('hash'),
            CardLanguage::French,
            $this->clock->now(),
        );
        $handler = new RegisterUserHandler(
            new HandleRacingUserRepository($this->users, $competitor),
            $this->tokens,
            $this->hasher,
            new SequentialTokenGenerator(),
            $this->mailer,
            $this->events,
            $this->clock,
        );

        $handler(new RegisterUser('jean@exemple.fr', 'Jean', 'motdepasse-long'));

        self::assertSame('jean-2', $this->handleOf('jean@exemple.fr'));
        self::assertCount(1, $this->mailer->confirmations);
        self::assertCount(1, $this->events->published);
    }

    private function handleOf(string $email): string
    {
        $user = $this->users->findByEmail(Email::fromString($email));
        self::assertNotNull($user);

        return $user->handle()->toString();
    }

    public function test_register_defaults_to_french_cards(): void
    {
        ($this->handler)(new RegisterUser('a@exemple.fr', 'Alice', 'motdepasse-long'));

        $user = $this->users->findByEmail(Email::fromString('a@exemple.fr'));
        self::assertNotNull($user);
        self::assertSame(CardLanguage::French, $user->cardLanguage());
    }

    public function test_register_publishes_domain_events(): void
    {
        ($this->handler)(new RegisterUser('a@exemple.fr', 'Alice', 'motdepasse-long'));

        self::assertCount(1, $this->events->published);
        self::assertInstanceOf(UserRegistered::class, $this->events->published[0]);
    }

    public function test_register_with_existing_email_sends_already_registered_and_creates_nothing(): void
    {
        ($this->handler)(new RegisterUser('jean@exemple.fr', 'Jean', 'motdepasse-long'));
        $existing = $this->users->findByEmail(Email::fromString('jean@exemple.fr'));
        $this->mailer->confirmations = [];
        $this->events->published = [];

        ($this->handler)(new RegisterUser(' JEAN@exemple.fr', 'Autre', 'autre-motdepasse'));

        self::assertSame(1, $this->users->search('', 1, 10)['total']);
        self::assertSame([$existing], $this->mailer->alreadyRegistered);
        self::assertSame([], $this->mailer->confirmations);
        self::assertCount(1, $this->tokens->all());
        self::assertSame([], $this->events->published);
    }

    public function test_register_hashes_the_password_even_for_an_existing_email(): void
    {
        ($this->handler)(new RegisterUser('jean@exemple.fr', 'Jean', 'motdepasse-long'));
        self::assertSame(1, $this->hasher->hashCalls);

        ($this->handler)(new RegisterUser('jean@exemple.fr', 'Jean', 'motdepasse-long'));

        self::assertSame(2, $this->hasher->hashCalls);
    }

    public function test_register_losing_a_race_on_the_email_falls_back_to_already_registered(): void
    {
        $competitor = User::register(
            UserId::generate(),
            Email::fromString('jean@exemple.fr'),
            DisplayName::fromString('Concurrent'),
            UserFactory::uniqueHandle(),
            HashedPassword::fromString('hash'),
            CardLanguage::French,
            $this->clock->now(),
        );
        $handler = new RegisterUserHandler(
            new RacingUserRepository($this->users, $competitor),
            $this->tokens,
            $this->hasher,
            new SequentialTokenGenerator(),
            $this->mailer,
            $this->events,
            $this->clock,
        );

        $handler(new RegisterUser('jean@exemple.fr', 'Jean', 'motdepasse-long'));

        self::assertSame(1, $this->users->search('', 1, 10)['total']);
        self::assertSame([$competitor], $this->mailer->alreadyRegistered);
        self::assertSame([], $this->mailer->confirmations);
        self::assertSame([], $this->tokens->all());
        self::assertSame([], $this->events->published);
    }

    public function test_register_rethrows_the_conflict_when_the_competitor_has_vanished(): void
    {
        $users = new class implements UserRepository {
            public function save(User $user): void
            {
                throw new EmailAlreadyUsed();
            }

            public function get(UserId $id): User
            {
                throw new UserNotFound();
            }

            public function getFresh(UserId $id): User
            {
                throw new UserNotFound();
            }

            public function findByEmail(Email $email): ?User
            {
                return null;
            }

            public function findByHandle(Handle $handle): ?User
            {
                return null;
            }

            public function handleExists(Handle $handle): bool
            {
                return false;
            }

            public function takenHandlesWithPrefix(string $prefix): array
            {
                return [];
            }

            public function remove(User $user): void
            {
            }

            public function findPendingCreatedBefore(\DateTimeImmutable $limit): array
            {
                return [];
            }

            public function countActiveAdmins(): int
            {
                return 0;
            }

            public function search(string $q, int $page, int $perPage): array
            {
                return ['items' => [], 'total' => 0];
            }
        };
        $handler = new RegisterUserHandler(
            $users,
            $this->tokens,
            $this->hasher,
            new SequentialTokenGenerator(),
            $this->mailer,
            $this->events,
            $this->clock,
        );

        $this->expectException(EmailAlreadyUsed::class);

        $handler(new RegisterUser('jean@exemple.fr', 'Jean', 'motdepasse-long'));
    }

    public function test_register_rejects_invalid_email(): void
    {
        $this->expectException(InvalidEmail::class);
        ($this->handler)(new RegisterUser('pas-un-email', 'Jean', 'motdepasse-long'));
    }

    public function test_register_rejects_invalid_password(): void
    {
        $this->expectException(InvalidPassword::class);
        ($this->handler)(new RegisterUser('a@exemple.fr', 'Jean', 'court'));
    }

    public function test_register_rejects_invalid_display_name(): void
    {
        $this->expectException(InvalidDisplayName::class);
        ($this->handler)(new RegisterUser('a@exemple.fr', 'J', 'motdepasse-long'));
    }

    public function test_register_rejects_invalid_card_language(): void
    {
        $this->expectException(InvalidCardLanguage::class);
        ($this->handler)(new RegisterUser('a@exemple.fr', 'Jean', 'motdepasse-long', 'xx'));
    }

    public function test_nothing_is_stored_when_input_is_invalid(): void
    {
        try {
            ($this->handler)(new RegisterUser('a@exemple.fr', 'Jean', 'court'));
            self::fail('expected exception');
        } catch (InvalidPassword) {
        }

        self::assertSame(0, $this->users->search('', 1, 10)['total']);
        self::assertSame([], $this->tokens->all());
        self::assertSame([], $this->mailer->confirmations);
    }

    public function test_register_takes_a_random_handle_after_losing_every_race(): void
    {
        $handler = new RegisterUserHandler(
            new HandleConflictingUserRepository($this->users, '/^jean(-\d{1,5})?$/D'),
            $this->tokens,
            $this->hasher,
            new SequentialTokenGenerator(),
            $this->mailer,
            $this->events,
            $this->clock,
        );

        $handler(new RegisterUser('jean@exemple.fr', 'Jean', 'motdepasse-long'));

        self::assertMatchesRegularExpression('/^jean-[a-z0-9]{6}$/', $this->handleOf('jean@exemple.fr'));
        self::assertCount(1, $this->mailer->confirmations);
    }
}
