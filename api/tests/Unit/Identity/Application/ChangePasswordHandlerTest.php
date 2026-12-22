<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Command\ChangePassword;
use App\Identity\Application\Command\ChangePasswordHandler;
use App\Identity\Application\Exception\InvalidCredentials;
use App\Identity\Domain\Event\PasswordChanged;
use App\Identity\Domain\Exception\InvalidPassword;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\UserId;
use App\Identity\Domain\VerificationToken;
use App\Identity\Domain\VerificationTokenId;
use App\Tests\Identity\DetachedUserRepository;
use App\Tests\Identity\InMemory\FakePasswordHasher;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use App\Tests\Identity\InMemory\InMemoryVerificationTokenRepository;
use App\Tests\Identity\UserFactory;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\SpyEventPublisher;
use PHPUnit\Framework\TestCase;

final class ChangePasswordHandlerTest extends TestCase
{
    private InMemoryUserRepository $users;
    private SpyEventPublisher $events;
    private FakePasswordHasher $hasher;
    private InMemoryVerificationTokenRepository $tokens;
    private ChangePasswordHandler $handler;
    private string $userId;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $user = UserFactory::active();
        $this->users->save($user);
        $this->userId = $user->id()->toString();
        $this->events = new SpyEventPublisher();
        $this->hasher = new FakePasswordHasher();
        $this->tokens = new InMemoryVerificationTokenRepository();
        $this->handler = new ChangePasswordHandler($this->users, $this->hasher, $this->tokens, $this->events, new FrozenClock());
    }

    public function test_the_password_is_changed_and_the_event_published(): void
    {
        ($this->handler)(new ChangePassword($this->userId, UserFactory::PASSWORD, 'nouveau-mot-de-passe'));

        $user = $this->users->get(UserId::fromString($this->userId));
        self::assertTrue($this->hasher->verify($user->passwordHash(), 'nouveau-mot-de-passe'));
        self::assertCount(1, $this->events->published);
        self::assertInstanceOf(PasswordChanged::class, $this->events->published[0]);
    }

    public function test_the_new_password_is_saved_in_the_repository(): void
    {
        // A repository handing out copies: the change only survives if the handler saves the user.
        $users = new DetachedUserRepository();
        $user = UserFactory::active();
        $users->save($user);
        $handler = new ChangePasswordHandler($users, $this->hasher, $this->tokens, $this->events, new FrozenClock());

        $handler(new ChangePassword($user->id()->toString(), UserFactory::PASSWORD, 'nouveau-mot-de-passe'));

        self::assertTrue($this->hasher->verify($users->get($user->id())->passwordHash(), 'nouveau-mot-de-passe'));
    }

    public function test_a_wrong_current_password_is_refused_and_nothing_changes(): void
    {
        try {
            ($this->handler)(new ChangePassword($this->userId, 'mauvais-mot-de-passe', 'nouveau-mot-de-passe'));
            self::fail('expected InvalidCredentials');
        } catch (InvalidCredentials) {
        }

        $user = $this->users->get(UserId::fromString($this->userId));
        self::assertTrue($this->hasher->verify($user->passwordHash(), UserFactory::PASSWORD));
        self::assertSame([], $this->events->published);
    }

    public function test_open_reset_tokens_are_removed_but_not_the_confirmation_token(): void
    {
        $id = UserId::fromString($this->userId);
        $now = new \DateTimeImmutable('2026-01-01 10:00:00+00:00');
        $this->tokens->save(VerificationToken::issue(VerificationTokenId::generate(), $id, TokenPurpose::PasswordReset, 'reset-hash', $now));
        $this->tokens->save(VerificationToken::issue(VerificationTokenId::generate(), $id, TokenPurpose::EmailConfirmation, 'confirm-hash', $now));

        ($this->handler)(new ChangePassword($this->userId, UserFactory::PASSWORD, 'nouveau-mot-de-passe'));

        self::assertNull($this->tokens->findByHash('reset-hash'));
        self::assertNotNull($this->tokens->findByHash('confirm-hash'));
    }

    public function test_reset_tokens_survive_a_refused_change(): void
    {
        $now = new \DateTimeImmutable('2026-01-01 10:00:00+00:00');
        $this->tokens->save(VerificationToken::issue(VerificationTokenId::generate(), UserId::fromString($this->userId), TokenPurpose::PasswordReset, 'reset-hash', $now));

        foreach (['mauvais-mot-de-passe' => 'nouveau-mot-de-passe', UserFactory::PASSWORD => 'court'] as $current => $new) {
            try {
                ($this->handler)(new ChangePassword($this->userId, $current, $new));
                self::fail('expected a refusal');
            } catch (InvalidCredentials|InvalidPassword) {
            }
        }

        self::assertNotNull($this->tokens->findByHash('reset-hash'));
    }

    public function test_a_weak_new_password_is_refused(): void
    {
        $this->expectException(InvalidPassword::class);

        ($this->handler)(new ChangePassword($this->userId, UserFactory::PASSWORD, 'court'));
    }
}
