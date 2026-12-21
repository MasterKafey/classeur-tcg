<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Command\ConfirmEmail;
use App\Identity\Application\Command\ConfirmEmailHandler;
use App\Identity\Application\Command\RegisterUser;
use App\Identity\Application\Command\RegisterUserHandler;
use App\Identity\Domain\Email;
use App\Identity\Domain\Event\EmailConfirmed;
use App\Identity\Domain\Exception\AccountBlocked;
use App\Identity\Domain\Exception\InvalidToken;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\UserId;
use App\Identity\Domain\UserStatus;
use App\Identity\Domain\VerificationToken;
use App\Identity\Domain\VerificationTokenId;
use App\Tests\Identity\InMemory\FakePasswordHasher;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use App\Tests\Identity\InMemory\InMemoryVerificationTokenRepository;
use App\Tests\Identity\InMemory\LosingRaceTokenRepository;
use App\Tests\Identity\InMemory\SequentialTokenGenerator;
use App\Tests\Identity\InMemory\SpyIdentityMailer;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\ImmediateTransactionalSession;
use App\Tests\Shared\SpyEventPublisher;
use PHPUnit\Framework\TestCase;

final class ConfirmEmailHandlerTest extends TestCase
{
    private InMemoryUserRepository $users;
    private InMemoryVerificationTokenRepository $tokens;
    private SpyEventPublisher $events;
    private FrozenClock $clock;
    private ConfirmEmailHandler $handler;
    private string $token;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->tokens = new InMemoryVerificationTokenRepository();
        $mailer = new SpyIdentityMailer();
        $this->events = new SpyEventPublisher();
        $this->clock = new FrozenClock();
        $register = new RegisterUserHandler(
            $this->users,
            $this->tokens,
            new FakePasswordHasher(),
            new SequentialTokenGenerator(),
            $mailer,
            $this->events,
            $this->clock,
        );
        $register(new RegisterUser('jean@exemple.fr', 'Jean', 'motdepasse-long'));
        $this->token = $mailer->confirmations[0]['token'];
        $this->events->published = [];
        $this->handler = new ConfirmEmailHandler($this->users, $this->tokens, $this->events, $this->clock, new ImmediateTransactionalSession());
    }

    public function test_confirm_email_activates_user_and_consumes_token(): void
    {
        ($this->handler)(new ConfirmEmail($this->token));

        $user = $this->users->findByEmail(Email::fromString('jean@exemple.fr'));
        self::assertNotNull($user);
        self::assertSame(UserStatus::Active, $user->status());
        self::assertEquals($this->clock->now(), $user->confirmedAt());
        self::assertEquals($this->clock->now(), $this->tokens->all()[0]->consumedAt());
        self::assertCount(1, $this->events->published);
        self::assertInstanceOf(EmailConfirmed::class, $this->events->published[0]);
    }

    public function test_confirm_email_twice_fails_with_invalid_token(): void
    {
        ($this->handler)(new ConfirmEmail($this->token));

        $this->expectException(InvalidToken::class);
        ($this->handler)(new ConfirmEmail($this->token));
    }

    public function test_confirm_email_with_expired_token_fails(): void
    {
        $this->clock->advance('+49 hours');

        try {
            ($this->handler)(new ConfirmEmail($this->token));
            self::fail('expected exception');
        } catch (InvalidToken) {
        }

        $user = $this->users->findByEmail(Email::fromString('jean@exemple.fr'));
        self::assertNotNull($user);
        self::assertSame(UserStatus::Pending, $user->status());
    }

    public function test_confirm_just_before_expiry_succeeds(): void
    {
        $this->clock->advance('+47 hours');

        ($this->handler)(new ConfirmEmail($this->token));

        $user = $this->users->findByEmail(Email::fromString('jean@exemple.fr'));
        self::assertNotNull($user);
        self::assertSame(UserStatus::Active, $user->status());
    }

    public function test_confirm_email_of_blocked_user_fails_and_leaves_token_unconsumed(): void
    {
        $user = $this->users->findByEmail(Email::fromString('jean@exemple.fr'));
        self::assertNotNull($user);
        $user->block();

        try {
            ($this->handler)(new ConfirmEmail($this->token));
            self::fail('expected exception');
        } catch (AccountBlocked) {
        }

        self::assertSame(UserStatus::Blocked, $user->status());
        self::assertNull($user->confirmedAt());
        $stored = $this->tokens->all()[0];
        self::assertNull($stored->consumedAt());
        self::assertTrue($stored->isUsableAt($this->clock->now()));
        self::assertSame([], $this->events->published);
    }

    public function test_a_token_whose_user_no_longer_exists_is_invalid(): void
    {
        $this->tokens->save(VerificationToken::issue(
            VerificationTokenId::generate(),
            UserId::generate(),
            TokenPurpose::EmailConfirmation,
            hash('sha256', 'orphan'),
            $this->clock->now(),
        ));

        $this->expectException(InvalidToken::class);
        ($this->handler)(new ConfirmEmail('orphan'));
    }

    public function test_losing_the_consumption_race_is_an_invalid_token_and_confirms_nothing(): void
    {
        $handler = new ConfirmEmailHandler($this->users, new LosingRaceTokenRepository($this->tokens), $this->events, $this->clock, new ImmediateTransactionalSession());

        try {
            $handler(new ConfirmEmail($this->token));
            self::fail('expected InvalidToken');
        } catch (InvalidToken) {
        }

        $user = $this->users->findByEmail(Email::fromString('jean@exemple.fr'));
        self::assertNotNull($user);
        self::assertSame(UserStatus::Pending, $user->status());
        self::assertSame([], $this->events->published);
    }

    public function test_confirm_unknown_token_fails(): void
    {
        $this->expectException(InvalidToken::class);
        ($this->handler)(new ConfirmEmail('inconnu'));
    }

    public function test_the_stored_hash_is_not_accepted_as_a_token(): void
    {
        $this->expectException(InvalidToken::class);
        ($this->handler)(new ConfirmEmail($this->tokens->all()[0]->hash()));
    }

    public function test_a_password_reset_token_cannot_confirm_an_email(): void
    {
        $user = $this->users->findByEmail(Email::fromString('jean@exemple.fr'));
        self::assertNotNull($user);
        $this->tokens->save(VerificationToken::issue(
            VerificationTokenId::generate(),
            $user->id(),
            TokenPurpose::PasswordReset,
            hash('sha256', 'reset-token'),
            $this->clock->now(),
        ));

        try {
            ($this->handler)(new ConfirmEmail('reset-token'));
            self::fail('expected exception');
        } catch (InvalidToken) {
        }

        self::assertSame(UserStatus::Pending, $user->status());
    }
}
