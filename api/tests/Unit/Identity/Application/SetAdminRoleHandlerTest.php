<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Command\SetAdminRole;
use App\Identity\Application\Command\SetAdminRoleHandler;
use App\Identity\Domain\AdminGuard;
use App\Identity\Domain\Exception\LastAdmin;
use App\Identity\Domain\Exception\UserNotFound;
use App\Identity\Domain\UserId;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use App\Tests\Identity\UserFactory;
use App\Tests\Shared\ImmediateTransactionalSession;
use PHPUnit\Framework\TestCase;

final class SetAdminRoleHandlerTest extends TestCase
{
    private InMemoryUserRepository $users;
    private ImmediateTransactionalSession $transaction;
    private SetAdminRoleHandler $handler;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->transaction = new ImmediateTransactionalSession();
        $this->handler = new SetAdminRoleHandler($this->users, new AdminGuard($this->users), $this->transaction);
    }

    public function test_the_role_can_be_granted(): void
    {
        $user = UserFactory::active();
        $this->users->save($user);

        ($this->handler)(new SetAdminRole($user->id()->toString(), true));

        self::assertTrue($this->users->get($user->id())->isAdmin());
        self::assertSame(['identity.admins'], $this->transaction->locks);
    }

    public function test_the_role_can_be_revoked_while_another_active_admin_remains(): void
    {
        $first = UserFactory::active(admin: true);
        $this->users->save($first);
        $this->users->save(UserFactory::active('autre@exemple.fr', admin: true));

        ($this->handler)(new SetAdminRole($first->id()->toString(), false));

        self::assertFalse($this->users->get($first->id())->isAdmin());
    }

    public function test_the_last_active_admin_keeps_the_role(): void
    {
        $admin = UserFactory::active(admin: true);
        $this->users->save($admin);

        try {
            ($this->handler)(new SetAdminRole($admin->id()->toString(), false));
            self::fail('expected LastAdmin');
        } catch (LastAdmin) {
        }

        self::assertTrue($this->users->get($admin->id())->isAdmin());
    }

    public function test_a_blocked_admin_does_not_count_as_a_remaining_admin(): void
    {
        $admin = UserFactory::active(admin: true);
        $blocked = UserFactory::active('bloque@exemple.fr', admin: true);
        $blocked->block();
        $this->users->save($admin);
        $this->users->save($blocked);

        $this->expectException(LastAdmin::class);

        ($this->handler)(new SetAdminRole($admin->id()->toString(), false));
    }

    public function test_an_unknown_user_is_not_found(): void
    {
        $this->expectException(UserNotFound::class);

        ($this->handler)(new SetAdminRole(UserId::generate()->toString(), true));
    }
}
