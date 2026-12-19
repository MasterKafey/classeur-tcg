<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Command\ChangePassword;
use App\Identity\Application\Command\ChangePasswordHandler;
use App\Identity\Application\Exception\InvalidCredentials;
use App\Identity\Domain\Event\PasswordChanged;
use App\Identity\Domain\Exception\InvalidPassword;
use App\Identity\Domain\UserId;
use App\Tests\Identity\InMemory\FakePasswordHasher;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use App\Tests\Identity\UserFactory;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\SpyEventPublisher;
use PHPUnit\Framework\TestCase;

final class ChangePasswordHandlerTest extends TestCase
{
    private InMemoryUserRepository $users;
    private SpyEventPublisher $events;
    private FakePasswordHasher $hasher;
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
        $this->handler = new ChangePasswordHandler($this->users, $this->hasher, $this->events, new FrozenClock());
    }

    public function test_the_password_is_changed_and_the_event_published(): void
    {
        ($this->handler)(new ChangePassword($this->userId, UserFactory::PASSWORD, 'nouveau-mot-de-passe'));

        $user = $this->users->get(UserId::fromString($this->userId));
        self::assertTrue($this->hasher->verify($user->passwordHash(), 'nouveau-mot-de-passe'));
        self::assertCount(1, $this->events->published);
        self::assertInstanceOf(PasswordChanged::class, $this->events->published[0]);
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

    public function test_a_weak_new_password_is_refused(): void
    {
        $this->expectException(InvalidPassword::class);

        ($this->handler)(new ChangePassword($this->userId, UserFactory::PASSWORD, 'court'));
    }
}
