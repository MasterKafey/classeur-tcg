<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Query\FindUserByEmail;
use App\Identity\Application\Query\FindUserByEmailHandler;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use App\Tests\Identity\UserFactory;
use PHPUnit\Framework\TestCase;

final class FindUserByEmailHandlerTest extends TestCase
{
    private InMemoryUserRepository $users;
    private FindUserByEmailHandler $handler;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->handler = new FindUserByEmailHandler($this->users);
    }

    public function test_it_finds_the_user_whatever_the_case(): void
    {
        $user = UserFactory::active('jean@exemple.fr');
        $this->users->save($user);
        $this->users->save(UserFactory::active('marie@exemple.fr'));

        $view = ($this->handler)(new FindUserByEmail('  Jean@EXEMPLE.fr '));

        self::assertNotNull($view);
        self::assertSame($user->id()->toString(), $view->id);
        self::assertSame('jean@exemple.fr', $view->email);
    }

    public function test_it_returns_null_for_an_unknown_or_invalid_address(): void
    {
        $this->users->save(UserFactory::active('jean@exemple.fr'));

        self::assertNull(($this->handler)(new FindUserByEmail('inconnu@exemple.fr')));
        self::assertNull(($this->handler)(new FindUserByEmail('pas une adresse')));
    }
}
