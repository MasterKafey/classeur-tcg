<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Command\RecordLogin;
use App\Identity\Application\Command\RecordLoginHandler;
use App\Identity\Domain\CardLanguage;
use App\Identity\Domain\DisplayName;
use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\UserNotFound;
use App\Identity\Domain\HashedPassword;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use App\Tests\Identity\UserFactory;
use App\Tests\Shared\FrozenClock;
use PHPUnit\Framework\TestCase;

final class RecordLoginHandlerTest extends TestCase
{
    public function test_it_records_the_login_instant(): void
    {
        $users = new InMemoryUserRepository();
        $clock = new FrozenClock('2026-03-04 05:06:07');
        $user = User::register(
            UserId::generate(),
            Email::fromString('jean@exemple.fr'),
            DisplayName::fromString('Jean'),
            UserFactory::uniqueHandle(),
            HashedPassword::fromString('hash'),
            CardLanguage::French,
            new \DateTimeImmutable('2026-01-01'),
        );
        $users->save($user);

        (new RecordLoginHandler($users, $clock))(new RecordLogin($user->id()->toString()));

        self::assertEquals($clock->now(), $users->get($user->id())->lastLoginAt());
    }

    public function test_it_fails_for_an_unknown_user(): void
    {
        $this->expectException(UserNotFound::class);

        (new RecordLoginHandler(new InMemoryUserRepository(), new FrozenClock()))(new RecordLogin(UserId::generate()->toString()));
    }
}
