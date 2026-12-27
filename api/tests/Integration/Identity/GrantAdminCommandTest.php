<?php

declare(strict_types=1);

namespace App\Tests\Integration\Identity;

use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\UserStatus;
use App\Tests\Identity\UserFactory;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class GrantAdminCommandTest extends KernelTestCase
{
    private function tester(): CommandTester
    {
        $kernel = self::bootKernel();

        return new CommandTester((new Application($kernel))->find('app:user:grant-admin'));
    }

    public function test_it_promotes_an_active_account(): void
    {
        $users = self::getContainer()->get(UserRepository::class);
        $user = UserFactory::active('jean@exemple.fr');
        $users->save($user);

        $tester = $this->tester();
        $exit = $tester->execute(['email' => ' Jean@Exemple.fr ']);

        self::assertSame(0, $exit);
        self::assertStringContainsString('jean@exemple.fr', $tester->getDisplay());
        self::assertTrue($users->get($user->id())->isAdmin());
    }

    public function test_it_is_idempotent(): void
    {
        $users = self::getContainer()->get(UserRepository::class);
        $users->save(UserFactory::active('jean@exemple.fr', admin: true));

        self::assertSame(0, $this->tester()->execute(['email' => 'jean@exemple.fr']));
    }

    public function test_an_unknown_account_fails_with_a_message(): void
    {
        $tester = $this->tester();

        self::assertSame(1, $tester->execute(['email' => 'inconnu@exemple.fr']));
        self::assertStringContainsString('inconnu@exemple.fr', $tester->getDisplay());
        self::assertStringContainsString('No account', $tester->getDisplay());
    }

    public function test_a_malformed_address_fails_with_a_message(): void
    {
        $tester = $this->tester();

        self::assertSame(1, $tester->execute(['email' => 'pas-un-email']));
        self::assertStringContainsString('not a valid e-mail address', $tester->getDisplay());
    }

    public function test_an_account_that_is_not_confirmed_is_refused(): void
    {
        $users = self::getContainer()->get(UserRepository::class);
        $user = UserFactory::active('jean@exemple.fr');
        $user->block();
        $users->save($user);
        self::assertSame(UserStatus::Blocked, $user->status());

        $tester = $this->tester();

        self::assertSame(1, $tester->execute(['email' => 'jean@exemple.fr']));
        self::assertStringContainsString('not active', $tester->getDisplay());
        self::assertFalse($users->get($user->id())->isAdmin());
    }

    public function test_a_pending_account_is_refused(): void
    {
        $users = self::getContainer()->get(UserRepository::class);
        $pending = \App\Identity\Domain\User::register(
            \App\Identity\Domain\UserId::generate(),
            \App\Identity\Domain\Email::fromString('attente@exemple.fr'),
            \App\Identity\Domain\DisplayName::fromString('Attente'),
            UserFactory::uniqueHandle(),
            \App\Identity\Domain\HashedPassword::fromString('x'),
            \App\Identity\Domain\CardLanguage::French,
            new \DateTimeImmutable(),
        );
        $users->save($pending);

        $tester = $this->tester();

        self::assertSame(1, $tester->execute(['email' => 'attente@exemple.fr']));
        self::assertStringContainsString('not active', $tester->getDisplay());
    }
}
