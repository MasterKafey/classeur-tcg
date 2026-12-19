<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Query\ListUsers;
use App\Identity\Application\Query\ListUsersHandler;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use App\Tests\Identity\UserFactory;
use PHPUnit\Framework\TestCase;

final class ListUsersHandlerTest extends TestCase
{
    private InMemoryUserRepository $users;
    private ListUsersHandler $handler;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->handler = new ListUsersHandler($this->users);
    }

    public function test_it_paginates_by_twenty(): void
    {
        for ($i = 1; $i <= 25; ++$i) {
            $this->users->save(UserFactory::active(\sprintf('user%02d@exemple.fr', $i)));
        }

        $first = ($this->handler)(new ListUsers('', 1));
        $second = ($this->handler)(new ListUsers('', 2));

        self::assertSame(25, $first['total']);
        self::assertSame(1, $first['page']);
        self::assertSame(20, $first['perPage']);
        self::assertCount(20, $first['items']);
        self::assertSame(2, $second['page']);
        self::assertCount(5, $second['items']);
    }

    public function test_it_searches_by_email_fragment_and_maps_a_view_without_secrets(): void
    {
        $this->users->save(UserFactory::active('jean@exemple.fr', admin: true));
        $this->users->save(UserFactory::active('marie@autre.org'));

        $result = ($this->handler)(new ListUsers('exemple', 1));

        self::assertSame(1, $result['total']);
        $view = $result['items'][0];
        self::assertSame('jean@exemple.fr', $view->email);
        self::assertSame('Jean', $view->displayName);
        self::assertSame(['ROLE_USER', 'ROLE_ADMIN'], $view->roles);
        self::assertSame('active', $view->status);
        self::assertSame('2026-01-01T10:00:00+00:00', $view->createdAt);
        self::assertNull($view->lastLoginAt);
        self::assertSame(['id', 'email', 'displayName', 'roles', 'status', 'createdAt', 'lastLoginAt'], array_keys(get_object_vars($view)));
    }

    public function test_the_last_login_is_formatted(): void
    {
        $user = UserFactory::active();
        $user->recordLogin(new \DateTimeImmutable('2026-02-03 04:05:06+00:00'));
        $this->users->save($user);

        $result = ($this->handler)(new ListUsers('', 1));

        self::assertSame('2026-02-03T04:05:06+00:00', $result['items'][0]->lastLoginAt);
    }
}
