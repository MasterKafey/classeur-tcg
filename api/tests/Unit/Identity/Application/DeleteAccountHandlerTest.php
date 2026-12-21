<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Command\DeleteAccount;
use App\Identity\Application\Command\DeleteAccountHandler;
use App\Identity\Application\Exception\InvalidCredentials;
use App\Identity\Domain\AdminGuard;
use App\Identity\Domain\Event\UserDeleted;
use App\Identity\Domain\Exception\LastAdmin;
use App\Identity\Domain\Exception\UserNotFound;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\UserId;
use App\Identity\Domain\VerificationToken;
use App\Identity\Domain\VerificationTokenId;
use App\Tests\Identity\InMemory\FakePasswordHasher;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use App\Tests\Identity\InMemory\InMemoryVerificationTokenRepository;
use App\Tests\Identity\UserFactory;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\ImmediateTransactionalSession;
use App\Tests\Shared\SpyEventPublisher;
use PHPUnit\Framework\TestCase;

final class DeleteAccountHandlerTest extends TestCase
{
    private InMemoryUserRepository $users;
    private InMemoryVerificationTokenRepository $tokens;
    private SpyEventPublisher $events;
    private ImmediateTransactionalSession $transaction;
    private FakePasswordHasher $hasher;
    private DeleteAccountHandler $handler;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->tokens = new InMemoryVerificationTokenRepository();
        $this->events = new SpyEventPublisher();
        $this->transaction = new ImmediateTransactionalSession();
        $this->hasher = new FakePasswordHasher();
        $this->handler = new DeleteAccountHandler(
            $this->users,
            $this->tokens,
            new AdminGuard($this->users),
            $this->hasher,
            $this->events,
            new FrozenClock(),
            $this->transaction,
        );
    }

    public function test_the_user_and_all_their_tokens_are_removed_and_the_event_published(): void
    {
        $user = UserFactory::active();
        $other = UserFactory::active('autre@exemple.fr');
        $this->users->save($user);
        $this->users->save($other);
        $now = new \DateTimeImmutable('2026-01-01 10:00:00+00:00');
        $this->tokens->save(VerificationToken::issue(VerificationTokenId::generate(), $user->id(), TokenPurpose::EmailConfirmation, 'h1', $now));
        $this->tokens->save(VerificationToken::issue(VerificationTokenId::generate(), $user->id(), TokenPurpose::PasswordReset, 'h2', $now));
        $this->tokens->save(VerificationToken::issue(VerificationTokenId::generate(), $other->id(), TokenPurpose::PasswordReset, 'h3', $now));

        ($this->handler)(new DeleteAccount($user->id()->toString(), UserFactory::PASSWORD));

        self::assertNull($this->users->findByEmail($user->email()));
        self::assertNotNull($this->users->findByEmail($other->email()));
        self::assertNull($this->tokens->findByHash('h1'));
        self::assertNull($this->tokens->findByHash('h2'));
        self::assertNotNull($this->tokens->findByHash('h3'));
        self::assertCount(1, $this->events->published);
        $event = $this->events->published[0];
        self::assertInstanceOf(UserDeleted::class, $event);
        self::assertTrue($user->id()->equals($event->userId));
        self::assertSame(['identity.admins'], $this->transaction->locks);
    }

    public function test_a_wrong_password_is_refused_and_nothing_is_removed(): void
    {
        $user = UserFactory::active();
        $this->users->save($user);

        try {
            ($this->handler)(new DeleteAccount($user->id()->toString(), 'mauvais-mot-de-passe'));
            self::fail('expected InvalidCredentials');
        } catch (InvalidCredentials) {
        }

        self::assertNotNull($this->users->findByEmail($user->email()));
        self::assertSame([], $this->events->published);
    }

    public function test_the_password_is_checked_under_the_lock(): void
    {
        $user = UserFactory::active();
        $this->users->save($user);
        $checks = [];
        $this->hasher->onVerify = function () use (&$checks): void {
            $checks[] = $this->transaction->active;
        };

        try {
            ($this->handler)(new DeleteAccount($user->id()->toString(), 'mauvais-mot-de-passe'));
            self::fail('expected InvalidCredentials');
        } catch (InvalidCredentials) {
        }

        self::assertSame([true], $checks, 'checked once, inside the transaction');
        self::assertSame(['identity.admins'], $this->transaction->locks);
    }

    public function test_the_last_active_admin_cannot_delete_their_account(): void
    {
        $admin = UserFactory::active(admin: true);
        $this->users->save($admin);

        try {
            ($this->handler)(new DeleteAccount($admin->id()->toString(), UserFactory::PASSWORD));
            self::fail('expected LastAdmin');
        } catch (LastAdmin) {
        }

        self::assertNotNull($this->users->findByEmail($admin->email()));
        self::assertSame([], $this->events->published);
    }

    public function test_an_admin_can_delete_their_account_when_another_admin_remains(): void
    {
        $admin = UserFactory::active(admin: true);
        $this->users->save($admin);
        $this->users->save(UserFactory::active('autre@exemple.fr', admin: true));

        ($this->handler)(new DeleteAccount($admin->id()->toString(), UserFactory::PASSWORD));

        self::assertNull($this->users->findByEmail($admin->email()));
    }

    public function test_an_unknown_user_is_not_found(): void
    {
        $this->expectException(UserNotFound::class);

        ($this->handler)(new DeleteAccount(UserId::generate()->toString(), UserFactory::PASSWORD));
    }
}
