<?php

declare(strict_types=1);

namespace App\Tests\Contract\Identity;

use App\Identity\Domain\CardLanguage;
use App\Identity\Domain\DisplayName;
use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\EmailAlreadyUsed;
use App\Identity\Domain\Exception\HandleAlreadyUsed;
use App\Identity\Domain\Exception\UserNotFound;
use App\Identity\Domain\Handle;
use App\Identity\Domain\HashedPassword;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\Role;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Identity\Domain\UserStatus;
use App\Tests\Identity\UserFactory;

/**
 * Behaviour every UserRepository implementation must honour (in-memory and Doctrine alike).
 */
trait UserRepositoryContract
{
    abstract protected function userRepository(): UserRepository;

    /**
     * Forgets what the repository may hold in memory, so that the next read really goes to the storage.
     */
    protected function forgetLoadedUsers(): void
    {
    }

    private function newUser(string $email = 'jean@exemple.fr', string $name = 'Jean', ?string $handle = null): User
    {
        return User::register(
            UserId::generate(),
            Email::fromString($email),
            DisplayName::fromString($name),
            null === $handle ? UserFactory::uniqueHandle() : Handle::fromString($handle),
            HashedPassword::fromString('$argon2id$hash'),
            CardLanguage::English,
            new \DateTimeImmutable('2026-01-01 10:00:00+00:00'),
        );
    }

    public function test_get_fresh_returns_the_stored_user_or_fails(): void
    {
        $repository = $this->userRepository();
        $user = $this->newUser();
        $repository->save($user);

        self::assertTrue($user->id()->equals($repository->getFresh($user->id())->id()));

        $this->expectException(UserNotFound::class);
        $repository->getFresh(UserId::generate());
    }

    public function test_save_then_get_round_trips_every_field(): void
    {
        $repository = $this->userRepository();
        $user = $this->newUser();
        $user->confirmEmail(new \DateTimeImmutable('2026-01-02 11:00:00+00:00'));
        $user->grantAdmin();
        $user->recordLogin(new \DateTimeImmutable('2026-01-03 12:00:00+00:00'));
        $user->changeHandle(Handle::fromString('jean-la-collectionneuse'));
        $user->makeProfilePublic();
        $repository->save($user);
        $this->forgetLoadedUsers();

        $loaded = $repository->get($user->id());

        self::assertTrue($user->id()->equals($loaded->id()));
        self::assertSame('jean@exemple.fr', $loaded->email()->toString());
        self::assertSame('Jean', $loaded->displayName()->toString());
        self::assertSame('$argon2id$hash', $loaded->passwordHash()->toString());
        self::assertSame(CardLanguage::English, $loaded->cardLanguage());
        self::assertSame(UserStatus::Active, $loaded->status());
        self::assertSame([Role::User, Role::Admin], $loaded->roles());
        self::assertEquals(new \DateTimeImmutable('2026-01-01 10:00:00+00:00'), $loaded->createdAt());
        self::assertEquals(new \DateTimeImmutable('2026-01-02 11:00:00+00:00'), $loaded->confirmedAt());
        self::assertEquals(new \DateTimeImmutable('2026-01-03 12:00:00+00:00'), $loaded->lastLoginAt());
        self::assertSame('jean-la-collectionneuse', $loaded->handle()->toString());
        self::assertTrue($loaded->isProfilePublic());
    }

    public function test_optional_dates_stay_null(): void
    {
        $repository = $this->userRepository();
        $user = $this->newUser();
        $repository->save($user);
        $this->forgetLoadedUsers();

        $loaded = $repository->get($user->id());

        self::assertNull($loaded->confirmedAt());
        self::assertNull($loaded->lastLoginAt());
        self::assertSame(UserStatus::Pending, $loaded->status());
        self::assertSame([Role::User], $loaded->roles());
        self::assertFalse($loaded->isProfilePublic());
    }

    public function test_saving_again_persists_changes(): void
    {
        $repository = $this->userRepository();
        $user = $this->newUser();
        $repository->save($user);
        $user->rename(DisplayName::fromString('Jeanne'));
        $user->block();
        $repository->save($user);
        $this->forgetLoadedUsers();

        $loaded = $repository->get($user->id());

        self::assertSame('Jeanne', $loaded->displayName()->toString());
        self::assertSame(UserStatus::Blocked, $loaded->status());
    }

    public function test_get_unknown_user_fails(): void
    {
        $this->expectException(UserNotFound::class);

        $this->userRepository()->get(UserId::generate());
    }

    public function test_find_by_email_ignores_case(): void
    {
        $repository = $this->userRepository();
        $user = $this->newUser('jean@exemple.fr');
        $repository->save($user);
        $this->forgetLoadedUsers();

        $found = $repository->findByEmail(Email::fromString('JEAN@Exemple.FR'));

        self::assertNotNull($found);
        self::assertTrue($user->id()->equals($found->id()));
        self::assertNull($repository->findByEmail(Email::fromString('autre@exemple.fr')));
    }

    public function test_saving_another_user_with_the_same_email_fails(): void
    {
        $repository = $this->userRepository();
        $repository->save($this->newUser('jean@exemple.fr'));

        $this->expectException(EmailAlreadyUsed::class);

        $repository->save($this->newUser('jean@exemple.fr', 'Autre'));
    }

    public function test_repository_is_usable_after_an_email_conflict(): void
    {
        $repository = $this->userRepository();
        $repository->save($this->newUser('jean@exemple.fr'));

        try {
            $repository->save($this->newUser('jean@exemple.fr', 'Autre'));
            self::fail('EmailAlreadyUsed expected');
        } catch (EmailAlreadyUsed) {
        }

        $repository->save($this->newUser('paul@exemple.fr', 'Paul'));

        self::assertNotNull($repository->findByEmail(Email::fromString('paul@exemple.fr')));
        self::assertNotNull($repository->findByEmail(Email::fromString('jean@exemple.fr')));
    }

    public function test_remove_deletes_the_user(): void
    {
        $repository = $this->userRepository();
        $user = $this->newUser();
        $repository->save($user);

        $repository->remove($user);
        $this->forgetLoadedUsers();

        self::assertNull($repository->findByEmail($user->email()));
        $this->expectException(UserNotFound::class);
        $repository->get($user->id());
    }

    public function test_find_pending_created_before_returns_only_old_unconfirmed_accounts(): void
    {
        $repository = $this->userRepository();
        $old = User::register(UserId::generate(), Email::fromString('a@exemple.fr'), DisplayName::fromString('A A'), UserFactory::uniqueHandle(), HashedPassword::fromString('h'), CardLanguage::French, new \DateTimeImmutable('2026-01-01 10:00:00+00:00'));
        $older = User::register(UserId::generate(), Email::fromString('b@exemple.fr'), DisplayName::fromString('B B'), UserFactory::uniqueHandle(), HashedPassword::fromString('h'), CardLanguage::French, new \DateTimeImmutable('2025-12-01 10:00:00+00:00'));
        $recent = User::register(UserId::generate(), Email::fromString('c@exemple.fr'), DisplayName::fromString('C C'), UserFactory::uniqueHandle(), HashedPassword::fromString('h'), CardLanguage::French, new \DateTimeImmutable('2026-01-10 10:00:00+00:00'));
        $confirmed = User::register(UserId::generate(), Email::fromString('d@exemple.fr'), DisplayName::fromString('D D'), UserFactory::uniqueHandle(), HashedPassword::fromString('h'), CardLanguage::French, new \DateTimeImmutable('2025-12-01 10:00:00+00:00'));
        $confirmed->confirmEmail(new \DateTimeImmutable('2025-12-01 11:00:00+00:00'));
        foreach ([$old, $older, $recent, $confirmed] as $user) {
            $repository->save($user);
        }
        $this->forgetLoadedUsers();

        $found = $repository->findPendingCreatedBefore(new \DateTimeImmutable('2026-01-05 00:00:00+00:00'));

        self::assertSame(['b@exemple.fr', 'a@exemple.fr'], array_map(static fn (User $user): string => $user->email()->toString(), $found));
    }

    public function test_count_active_admins_ignores_blocked_pending_and_members(): void
    {
        $repository = $this->userRepository();
        $now = new \DateTimeImmutable('2026-01-01 10:00:00+00:00');
        $active = $this->newUser('a@exemple.fr');
        $active->confirmEmail($now);
        $active->grantAdmin();
        $blocked = $this->newUser('b@exemple.fr');
        $blocked->confirmEmail($now);
        $blocked->grantAdmin();
        $blocked->block();
        // A pending account cannot be promoted (AccountNotActive); it is only a member here.
        $pending = $this->newUser('c@exemple.fr');
        $member = $this->newUser('d@exemple.fr');
        $member->confirmEmail($now);
        foreach ([$active, $blocked, $pending, $member] as $user) {
            $repository->save($user);
        }

        self::assertSame(1, $repository->countActiveAdmins());
    }

    public function test_search_filters_on_email_and_name(): void
    {
        $repository = $this->userRepository();
        $repository->save($this->newUser('jean@exemple.fr', 'Jean'));
        $repository->save($this->newUser('paul@exemple.fr', 'Paul'));
        $repository->save($this->newUser('marc@exemple.fr', 'Jeannot'));
        $repository->save($this->newUser('alice@jea.fr', 'Alice'));

        $result = $repository->search('jea', 1, 20);

        self::assertSame(3, $result['total']);
        self::assertCount(3, $result['items']);
        $emails = array_map(static fn (User $user): string => $user->email()->toString(), $result['items']);
        sort($emails);
        self::assertSame(['alice@jea.fr', 'jean@exemple.fr', 'marc@exemple.fr'], $emails);
        self::assertSame(1, $repository->search('PAUL', 1, 20)['total']);
    }

    public function test_search_treats_wildcards_literally(): void
    {
        $repository = $this->userRepository();
        $repository->save($this->newUser('jean@exemple.fr', 'Jean'));

        self::assertSame(0, $repository->search('%', 1, 20)['total']);
        self::assertSame(0, $repository->search('_ean', 1, 20)['total']);
    }

    public function test_search_paginates(): void
    {
        $repository = $this->userRepository();
        foreach (['a', 'b', 'c'] as $letter) {
            $repository->save($this->newUser($letter.'@exemple.fr', 'User '.$letter));
        }

        $first = $repository->search('', 1, 2);
        $second = $repository->search('', 2, 2);

        self::assertSame(3, $first['total']);
        self::assertCount(2, $first['items']);
        self::assertCount(1, $second['items']);
        self::assertCount(0, $repository->search('', 3, 2)['items']);
    }

    public function test_find_by_handle_and_handle_exists(): void
    {
        $repository = $this->userRepository();
        $user = $this->newUser(handle: 'etoily');
        $repository->save($user);
        $this->forgetLoadedUsers();

        $found = $repository->findByHandle(Handle::fromString('etoily'));

        self::assertNotNull($found);
        self::assertTrue($user->id()->equals($found->id()));
        self::assertTrue($repository->handleExists(Handle::fromString('etoily')));
        self::assertNull($repository->findByHandle(Handle::fromString('etoily-2')));
        self::assertFalse($repository->handleExists(Handle::fromString('etoily-2')));
    }

    public function test_saving_another_user_with_the_same_handle_fails(): void
    {
        $repository = $this->userRepository();
        $repository->save($this->newUser('jean@exemple.fr', handle: 'etoily'));

        $this->expectException(HandleAlreadyUsed::class);

        $repository->save($this->newUser('paul@exemple.fr', handle: 'etoily'));
    }

    public function test_taking_the_handle_of_another_user_fails_and_the_repository_stays_usable(): void
    {
        $repository = $this->userRepository();
        $repository->save($this->newUser('jean@exemple.fr', handle: 'etoily'));
        $paul = $this->newUser('paul@exemple.fr', handle: 'paul');
        $repository->save($paul);

        $paul->changeHandle(Handle::fromString('etoily'));
        try {
            $repository->save($paul);
            self::fail('HandleAlreadyUsed expected');
        } catch (HandleAlreadyUsed) {
        }
        $this->forgetLoadedUsers();

        $repository->save($this->newUser('marc@exemple.fr', handle: 'marc'));
        self::assertTrue($repository->handleExists(Handle::fromString('marc')));
    }

    public function test_an_abandoned_handle_can_be_taken_at_once(): void
    {
        $repository = $this->userRepository();
        $jean = $this->newUser('jean@exemple.fr', handle: 'etoily');
        $repository->save($jean);
        $jean->changeHandle(Handle::fromString('jean'));
        $repository->save($jean);

        $repository->save($this->newUser('paul@exemple.fr', handle: 'etoily'));

        self::assertTrue($repository->handleExists(Handle::fromString('etoily')));
    }

    public function test_taken_handles_with_prefix_lists_the_handles_starting_with_it(): void
    {
        $repository = $this->userRepository();
        foreach (['jean', 'jean-2', 'jeanne', 'paul', 'xjean'] as $i => $handle) {
            $repository->save($this->newUser('u'.$i.'@exemple.fr', handle: $handle));
        }
        $this->forgetLoadedUsers();

        $taken = $repository->takenHandlesWithPrefix('jean');
        sort($taken);

        self::assertSame(['jean', 'jean-2', 'jeanne'], $taken);
        self::assertSame([], $repository->takenHandlesWithPrefix('inconnu'));
    }

    public function test_taken_handles_with_prefix_treats_wildcards_literally(): void
    {
        $repository = $this->userRepository();
        $repository->save($this->newUser(handle: 'jean'));

        self::assertSame([], $repository->takenHandlesWithPrefix('j_an'));
        self::assertSame([], $repository->takenHandlesWithPrefix('%'));
    }
}
