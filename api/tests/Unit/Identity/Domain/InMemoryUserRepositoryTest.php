<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\CardLanguage;
use App\Identity\Domain\DisplayName;
use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\EmailAlreadyUsed;
use App\Identity\Domain\Exception\UserNotFound;
use App\Identity\Domain\HashedPassword;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use PHPUnit\Framework\TestCase;

final class InMemoryUserRepositoryTest extends TestCase
{
    private function user(string $email, string $name = 'Test'): User
    {
        return User::register(
            UserId::generate(),
            Email::fromString($email),
            DisplayName::fromString($name),
            HashedPassword::fromString('hash'),
            CardLanguage::French,
            new \DateTimeImmutable('2026-01-01 10:00:00'),
        );
    }

    public function test_save_get_find_and_remove(): void
    {
        $repository = new InMemoryUserRepository();
        $user = $this->user('a@exemple.fr');

        $repository->save($user);

        self::assertSame($user, $repository->get($user->id()));
        self::assertSame($user, $repository->findByEmail(Email::fromString('A@exemple.fr')));
        self::assertNull($repository->findByEmail(Email::fromString('b@exemple.fr')));

        $repository->remove($user);

        self::assertNull($repository->findByEmail(Email::fromString('a@exemple.fr')));
        $this->expectException(UserNotFound::class);
        $repository->get($user->id());
    }

    public function test_saving_another_user_with_the_same_email_fails(): void
    {
        $repository = new InMemoryUserRepository();
        $repository->save($this->user('a@exemple.fr'));

        $this->expectException(EmailAlreadyUsed::class);

        $repository->save($this->user('a@exemple.fr'));
    }

    public function test_saving_the_same_user_again_is_fine(): void
    {
        $repository = new InMemoryUserRepository();
        $user = $this->user('a@exemple.fr');
        $repository->save($user);
        $repository->save($user);

        self::assertSame(1, $repository->search('', 1, 10)['total']);
    }

    public function test_count_active_admins_ignores_blocked_pending_and_members(): void
    {
        $repository = new InMemoryUserRepository();
        $now = new \DateTimeImmutable('2026-01-01 10:00:00');
        $active = $this->user('a@exemple.fr');
        $active->confirmEmail($now);
        $active->grantAdmin();
        $blocked = $this->user('b@exemple.fr');
        $blocked->confirmEmail($now);
        $blocked->grantAdmin();
        $blocked->block();
        $pending = $this->user('c@exemple.fr');
        $pending->grantAdmin();
        $member = $this->user('d@exemple.fr');
        $member->confirmEmail($now);
        foreach ([$active, $blocked, $pending, $member] as $user) {
            $repository->save($user);
        }

        self::assertSame(1, $repository->countActiveAdmins());
    }

    public function test_search_filters_on_email_and_name_and_paginates(): void
    {
        $repository = new InMemoryUserRepository();
        $repository->save($this->user('alice@exemple.fr', 'Alice'));
        $repository->save($this->user('bob@exemple.fr', 'Bob'));
        $repository->save($this->user('carl@alicia.fr', 'Carl'));

        $byText = $repository->search('ALIC', 1, 10);
        self::assertSame(2, $byText['total']);
        self::assertCount(2, $byText['items']);

        $byName = $repository->search('bob', 1, 10);
        self::assertSame(1, $byName['total']);

        $all = $repository->search('', 1, 2);
        self::assertSame(3, $all['total']);
        self::assertCount(2, $all['items']);
        self::assertCount(1, $repository->search('', 2, 2)['items']);
        self::assertCount(0, $repository->search('', 3, 2)['items']);
    }
}
