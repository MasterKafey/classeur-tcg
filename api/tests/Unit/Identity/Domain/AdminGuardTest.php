<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\AdminGuard;
use App\Identity\Domain\CardLanguage;
use App\Identity\Domain\DisplayName;
use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\CannotBlockSelf;
use App\Identity\Domain\Exception\LastAdmin;
use App\Identity\Domain\HashedPassword;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use App\Tests\Identity\UserFactory;
use PHPUnit\Framework\TestCase;

final class AdminGuardTest extends TestCase
{
    private InMemoryUserRepository $users;
    private AdminGuard $guard;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->guard = new AdminGuard($this->users);
    }

    private function user(string $email, bool $admin, bool $blocked = false): User
    {
        $now = new \DateTimeImmutable('2026-01-01 10:00:00');
        $user = User::register(
            UserId::generate(),
            Email::fromString($email),
            DisplayName::fromString('Test'),
            UserFactory::uniqueHandle(),
            HashedPassword::fromString('hash'),
            CardLanguage::French,
            $now,
        );
        $user->confirmEmail($now);
        if ($admin) {
            $user->grantAdmin();
        }
        if ($blocked) {
            $user->block();
        }
        $this->users->save($user);

        return $user;
    }

    public function test_the_only_active_admin_cannot_lose_admin(): void
    {
        $admin = $this->user('a@exemple.fr', true);

        $this->expectException(LastAdmin::class);

        $this->guard->assertCanLoseAdmin($admin);
    }

    public function test_an_admin_can_lose_admin_when_another_one_remains(): void
    {
        $admin = $this->user('a@exemple.fr', true);
        $this->user('b@exemple.fr', true);

        $this->guard->assertCanLoseAdmin($admin);

        $this->addToAssertionCount(1);
    }

    public function test_a_blocked_admin_does_not_count_as_remaining(): void
    {
        $admin = $this->user('a@exemple.fr', true);
        $this->user('b@exemple.fr', true, true);

        $this->expectException(LastAdmin::class);

        $this->guard->assertCanLoseAdmin($admin);
    }

    public function test_a_non_admin_can_always_lose_admin(): void
    {
        $this->user('a@exemple.fr', true);
        $member = $this->user('b@exemple.fr', false);

        $this->guard->assertCanLoseAdmin($member);

        $this->addToAssertionCount(1);
    }

    public function test_an_admin_cannot_block_themself(): void
    {
        $admin = $this->user('a@exemple.fr', true);
        $this->user('b@exemple.fr', true);

        $this->expectException(CannotBlockSelf::class);

        $this->guard->assertCanBlock($admin, $admin);
    }

    public function test_blocking_the_last_admin_is_refused(): void
    {
        $actor = $this->user('a@exemple.fr', false);
        $last = $this->user('b@exemple.fr', true);

        $this->expectException(LastAdmin::class);

        $this->guard->assertCanBlock($actor, $last);
    }

    public function test_blocking_another_admin_is_allowed_when_one_remains(): void
    {
        $actor = $this->user('a@exemple.fr', true);
        $other = $this->user('b@exemple.fr', true);

        $this->guard->assertCanBlock($actor, $other);

        $this->addToAssertionCount(1);
    }

    public function test_blocking_oneself_is_refused_as_such_even_for_the_last_admin(): void
    {
        $last = $this->user('a@exemple.fr', true);

        // The more specific refusal wins: the admin is told they cannot block themself, not that they are the last one.
        $this->expectException(CannotBlockSelf::class);

        $this->guard->assertCanBlock($last, $last);
    }

    public function test_a_blocked_admin_can_lose_admin_even_when_no_active_admin_remains(): void
    {
        $blocked = $this->user('a@exemple.fr', true, true);

        // Not an active admin: removing their role cannot leave the site without an active administrator.
        $this->guard->assertCanLoseAdmin($blocked);

        $this->addToAssertionCount(1);
    }

    public function test_blocking_a_member_is_allowed(): void
    {
        $actor = $this->user('a@exemple.fr', true);
        $member = $this->user('b@exemple.fr', false);

        $this->guard->assertCanBlock($actor, $member);

        $this->addToAssertionCount(1);
    }
}
