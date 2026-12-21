<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Command\ConfirmEmail;
use App\Identity\Application\Command\ConfirmEmailHandler;
use App\Identity\Application\Command\RegisterUser;
use App\Identity\Application\Command\RegisterUserHandler;
use App\Identity\Application\Command\RequestPasswordReset;
use App\Identity\Application\Command\RequestPasswordResetHandler;
use App\Identity\Application\Command\ResetPassword;
use App\Identity\Application\Command\ResetPasswordHandler;
use App\Identity\Domain\Email;
use App\Identity\Domain\Event\EmailConfirmed;
use App\Identity\Domain\Event\PasswordChanged;
use App\Identity\Domain\Exception\InvalidPassword;
use App\Identity\Domain\Exception\InvalidToken;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\User;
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

final class ResetPasswordHandlerTest extends TestCase
{
    private const NEW_PASSWORD = 'nouveau-mot-de-passe';

    private InMemoryUserRepository $users;
    private InMemoryVerificationTokenRepository $tokens;
    private SpyIdentityMailer $mailer;
    private SpyEventPublisher $events;
    private FrozenClock $clock;
    private FakePasswordHasher $hasher;
    private ResetPasswordHandler $handler;
    private RequestPasswordResetHandler $request;
    private string $confirmationToken;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->tokens = new InMemoryVerificationTokenRepository();
        $this->mailer = new SpyIdentityMailer();
        $this->events = new SpyEventPublisher();
        $this->clock = new FrozenClock();
        $this->hasher = new FakePasswordHasher();
        $generator = new SequentialTokenGenerator();
        $register = new RegisterUserHandler($this->users, $this->tokens, $this->hasher, $generator, $this->mailer, $this->events, $this->clock);
        $register(new RegisterUser('jean@exemple.fr', 'Jean', 'motdepasse-long'));
        $this->confirmationToken = $this->mailer->confirmations[0]['token'];
        $this->request = new RequestPasswordResetHandler($this->users, $this->tokens, $generator, $this->mailer, $this->clock);
        $this->handler = new ResetPasswordHandler($this->users, $this->tokens, $this->hasher, $this->events, $this->clock, new ImmediateTransactionalSession());
        $this->events->published = [];
    }

    private function requestToken(): string
    {
        ($this->request)(new RequestPasswordReset('jean@exemple.fr'));

        return array_last($this->mailer->passwordResets)['token'] ?? self::fail('no reset e-mail sent');
    }

    private function user(): User
    {
        $user = $this->users->findByEmail(Email::fromString('jean@exemple.fr'));
        self::assertNotNull($user);

        return $user;
    }

    private function assertRejected(string $token, string $password = self::NEW_PASSWORD): void
    {
        try {
            ($this->handler)(new ResetPassword($token, $password));
            self::fail('expected InvalidToken');
        } catch (InvalidToken) {
        }
    }

    public function test_a_reset_changes_the_password_and_publishes_the_events(): void
    {
        $token = $this->requestToken();

        ($this->handler)(new ResetPassword($token, self::NEW_PASSWORD));

        self::assertTrue($this->hasher->verify($this->user()->passwordHash(), self::NEW_PASSWORD));
        self::assertFalse($this->hasher->verify($this->user()->passwordHash(), 'motdepasse-long'));
        self::assertSame(
            [PasswordChanged::class, EmailConfirmed::class],
            array_map(static fn (object $event): string => $event::class, $this->events->published),
        );
        $stored = $this->tokens->findByHash(hash('sha256', $token));
        self::assertNotNull($stored);
        self::assertEquals($this->clock->now(), $stored->consumedAt());
    }

    public function test_a_reset_confirms_a_pending_account(): void
    {
        ($this->handler)(new ResetPassword($this->requestToken(), self::NEW_PASSWORD));

        self::assertSame(UserStatus::Active, $this->user()->status());
        self::assertEquals($this->clock->now(), $this->user()->confirmedAt());
    }

    public function test_a_reset_of_an_active_account_publishes_only_password_changed(): void
    {
        $this->user()->confirmEmail($this->clock->now());
        $this->user()->pullEvents();
        $token = $this->requestToken();

        ($this->handler)(new ResetPassword($token, self::NEW_PASSWORD));

        self::assertCount(1, $this->events->published);
        self::assertInstanceOf(PasswordChanged::class, $this->events->published[0]);
    }

    public function test_other_reset_tokens_of_the_user_are_removed_but_not_the_confirmation_token(): void
    {
        $token = $this->requestToken();
        $this->tokens->save(VerificationToken::issue(VerificationTokenId::generate(), $this->user()->id(), TokenPurpose::PasswordReset, 'other-hash', $this->clock->now()));

        ($this->handler)(new ResetPassword($token, self::NEW_PASSWORD));

        self::assertNull($this->tokens->findByHash('other-hash'));
        self::assertNotNull($this->tokens->findByHash(hash('sha256', $this->confirmationToken)));
        // The consumed token itself stays, as a record of its use.
        self::assertNotNull($this->tokens->findByHash(hash('sha256', $token)));
    }

    public function test_the_token_cannot_be_used_twice(): void
    {
        $token = $this->requestToken();
        ($this->handler)(new ResetPassword($token, self::NEW_PASSWORD));

        $this->assertRejected($token, 'encore-un-autre-mot-de-passe');

        self::assertTrue($this->hasher->verify($this->user()->passwordHash(), self::NEW_PASSWORD));
    }

    public function test_a_token_older_than_one_hour_is_rejected(): void
    {
        $token = $this->requestToken();
        $this->clock->advance('+61 minutes');

        $this->assertRejected($token);

        self::assertTrue($this->hasher->verify($this->user()->passwordHash(), 'motdepasse-long'));
    }

    public function test_the_exact_expiry_instant_is_expired_and_one_second_before_is_valid(): void
    {
        $token = $this->requestToken();
        $this->clock->advance('+60 minutes');
        $this->assertRejected($token);

        $token = $this->requestToken();
        $this->clock->advance('+3599 seconds');
        ($this->handler)(new ResetPassword($token, self::NEW_PASSWORD));

        self::assertTrue($this->hasher->verify($this->user()->passwordHash(), self::NEW_PASSWORD));
    }

    public function test_a_confirmation_token_cannot_reset_a_password(): void
    {
        $this->assertRejected($this->confirmationToken);

        self::assertSame(UserStatus::Pending, $this->user()->status());
        self::assertTrue($this->hasher->verify($this->user()->passwordHash(), 'motdepasse-long'));
    }

    public function test_a_reset_token_cannot_confirm_an_email(): void
    {
        $token = $this->requestToken();
        $confirm = new ConfirmEmailHandler($this->users, $this->tokens, $this->events, $this->clock, new ImmediateTransactionalSession());

        $this->expectException(InvalidToken::class);
        $confirm(new ConfirmEmail($token));
    }

    public function test_an_unknown_token_and_the_stored_hash_are_rejected(): void
    {
        $token = $this->requestToken();

        $this->assertRejected('inconnu');
        $this->assertRejected(hash('sha256', $token));
        self::assertTrue($this->hasher->verify($this->user()->passwordHash(), 'motdepasse-long'));
    }

    public function test_a_weak_password_is_rejected_and_the_token_stays_usable(): void
    {
        $token = $this->requestToken();

        try {
            ($this->handler)(new ResetPassword($token, 'court'));
            self::fail('expected InvalidPassword');
        } catch (InvalidPassword) {
        }

        $stored = $this->tokens->findByHash(hash('sha256', $token));
        self::assertNotNull($stored);
        self::assertTrue($stored->isUsableAt($this->clock->now()));
        self::assertSame([], $this->events->published);

        ($this->handler)(new ResetPassword($token, self::NEW_PASSWORD));
    }

    public function test_a_blocked_account_gets_invalid_token_and_the_token_is_not_consumed(): void
    {
        $token = $this->requestToken();
        $this->user()->block();

        $this->assertRejected($token);

        $stored = $this->tokens->findByHash(hash('sha256', $token));
        self::assertNotNull($stored);
        self::assertNull($stored->consumedAt());
        self::assertTrue($this->hasher->verify($this->user()->passwordHash(), 'motdepasse-long'));
        self::assertSame([], $this->events->published);
    }

    public function test_losing_the_consumption_race_is_an_invalid_token_and_changes_nothing(): void
    {
        $token = $this->requestToken();
        $handler = new ResetPasswordHandler($this->users, new LosingRaceTokenRepository($this->tokens), $this->hasher, $this->events, $this->clock, new ImmediateTransactionalSession());

        try {
            $handler(new ResetPassword($token, self::NEW_PASSWORD));
            self::fail('expected InvalidToken');
        } catch (InvalidToken) {
        }

        self::assertTrue($this->hasher->verify($this->user()->passwordHash(), 'motdepasse-long'));
        self::assertSame(UserStatus::Pending, $this->user()->status());
        self::assertSame([], $this->events->published);
    }

    public function test_a_token_whose_user_no_longer_exists_is_invalid(): void
    {
        $this->tokens->save(VerificationToken::issue(
            VerificationTokenId::generate(),
            UserId::generate(),
            TokenPurpose::PasswordReset,
            hash('sha256', 'orphan'),
            $this->clock->now(),
        ));

        $this->assertRejected('orphan');
        self::assertSame([], $this->events->published);
    }
}
