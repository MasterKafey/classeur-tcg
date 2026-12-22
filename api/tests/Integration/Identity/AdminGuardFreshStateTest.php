<?php

declare(strict_types=1);

namespace App\Tests\Integration\Identity;

use App\Identity\Application\Command\DeleteAccount;
use App\Identity\Application\Command\SetAdminRole;
use App\Identity\Application\Command\SetBlocked;
use App\Identity\Domain\Exception\LastAdmin;
use App\Identity\Domain\PlainPassword;
use App\Identity\Domain\Port\PasswordHasher;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\UserId;
use App\Identity\Domain\UserStatus;
use App\Shared\Application\CommandBus;
use App\Tests\Identity\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Guard decisions must use the database state read under the lock, not an instance cached earlier in the request.
 */
final class AdminGuardFreshStateTest extends KernelTestCase
{
    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine')->getConnection();
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    /**
     * Two active administrators, both loaded in the identity map, then a concurrent request blocks the second.
     *
     * @return array{string, string} ids of the first and of the second administrator
     */
    private function twoAdminsWhereTheSecondGetsBlockedBehindOurBack(): array
    {
        $users = self::getContainer()->get(UserRepository::class);
        $first = UserFactory::active('un@exemple.fr', admin: true);
        $second = UserFactory::active('deux@exemple.fr', admin: true);
        $users->save($first);
        $users->save($second);
        // Both are now cached by the EntityManager, as the security layer would have loaded them.
        $users->get($first->id());
        $users->get($second->id());

        $this->connection()->executeStatement('UPDATE identity_user SET status = :status WHERE id = :id', ['status' => UserStatus::Blocked->value, 'id' => $second->id()->toString()]);

        return [$first->id()->toString(), $second->id()->toString()];
    }

    public function test_get_fresh_reflects_a_row_changed_behind_the_identity_map(): void
    {
        $users = self::getContainer()->get(UserRepository::class);
        $user = UserFactory::active('un@exemple.fr');
        $users->save($user);
        $users->get($user->id());
        $this->connection()->executeStatement('UPDATE identity_user SET admin = true WHERE id = :id', ['id' => $user->id()->toString()]);

        self::assertFalse($users->get($user->id())->isAdmin());
        self::assertTrue($users->getFresh($user->id())->isAdmin());
    }

    public function test_revoking_the_role_sees_that_the_other_admin_is_now_blocked(): void
    {
        [$first] = $this->twoAdminsWhereTheSecondGetsBlockedBehindOurBack();

        $this->expectException(LastAdmin::class);

        self::getContainer()->get(CommandBus::class)->dispatch(new SetAdminRole($first, false));
    }

    public function test_deleting_the_account_sees_that_the_other_admin_is_now_blocked(): void
    {
        [$first] = $this->twoAdminsWhereTheSecondGetsBlockedBehindOurBack();
        // The stored hash is not a real one: replace it with the hash of the factory password.
        $hash = self::getContainer()->get(PasswordHasher::class)->hash(PlainPassword::fromString(UserFactory::PASSWORD));
        $this->connection()->executeStatement('UPDATE identity_user SET password_hash = :hash WHERE id = :id', ['hash' => $hash->toString(), 'id' => $first]);
        self::getContainer()->get(UserRepository::class)->getFresh(UserId::fromString($first));

        $this->expectException(LastAdmin::class);

        self::getContainer()->get(CommandBus::class)->dispatch(new DeleteAccount($first, UserFactory::PASSWORD));
    }

    public function test_blocking_the_other_admin_sees_that_the_actor_is_the_only_remaining_one(): void
    {
        [$first] = $this->twoAdminsWhereTheSecondGetsBlockedBehindOurBack();
        // A third account (not admin) acts on the first administrator, who is now the last active one.
        $users = self::getContainer()->get(UserRepository::class);
        $actor = UserFactory::active('acteur@exemple.fr');
        $users->save($actor);

        $this->expectException(LastAdmin::class);

        self::getContainer()->get(CommandBus::class)->dispatch(new SetBlocked($actor->id()->toString(), $first, true));
    }
}
