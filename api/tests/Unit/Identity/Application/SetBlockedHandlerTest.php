<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Command\SetBlocked;
use App\Identity\Application\Command\SetBlockedHandler;
use App\Identity\Domain\AdminGuard;
use App\Identity\Domain\Exception\CannotBlockSelf;
use App\Identity\Domain\Exception\LastAdmin;
use App\Identity\Domain\UserStatus;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use App\Tests\Identity\UserFactory;
use App\Tests\Shared\ImmediateTransactionalSession;
use PHPUnit\Framework\TestCase;

final class SetBlockedHandlerTest extends TestCase
{
    private InMemoryUserRepository $users;
    private ImmediateTransactionalSession $transaction;
    private SetBlockedHandler $handler;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->transaction = new ImmediateTransactionalSession();
        $this->handler = new SetBlockedHandler($this->users, new AdminGuard($this->users), $this->transaction);
    }

    public function test_an_admin_blocks_then_unblocks_a_user(): void
    {
        $admin = UserFactory::active(admin: true);
        $user = UserFactory::active('autre@exemple.fr');
        $this->users->save($admin);
        $this->users->save($user);

        ($this->handler)(new SetBlocked($admin->id()->toString(), $user->id()->toString(), true));
        self::assertSame(UserStatus::Blocked, $this->users->get($user->id())->status());
        self::assertSame(['identity.admins'], $this->transaction->locks);

        ($this->handler)(new SetBlocked($admin->id()->toString(), $user->id()->toString(), false));
        self::assertSame(UserStatus::Active, $this->users->get($user->id())->status());
    }

    public function test_an_admin_cannot_block_themselves(): void
    {
        $admin = UserFactory::active(admin: true);
        $this->users->save($admin);
        $this->users->save(UserFactory::active('autre@exemple.fr', admin: true));

        try {
            ($this->handler)(new SetBlocked($admin->id()->toString(), $admin->id()->toString(), true));
            self::fail('expected CannotBlockSelf');
        } catch (CannotBlockSelf) {
        }

        self::assertSame(UserStatus::Active, $this->users->get($admin->id())->status());
    }

    public function test_the_last_active_admin_cannot_be_blocked_by_another_account(): void
    {
        $actor = UserFactory::active('acteur@exemple.fr');
        $admin = UserFactory::active(admin: true);
        $this->users->save($actor);
        $this->users->save($admin);

        $this->expectException(LastAdmin::class);

        ($this->handler)(new SetBlocked($actor->id()->toString(), $admin->id()->toString(), true));
    }
}
