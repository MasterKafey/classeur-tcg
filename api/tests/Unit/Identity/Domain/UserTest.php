<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\CardLanguage;
use App\Identity\Domain\DisplayName;
use App\Identity\Domain\Email;
use App\Identity\Domain\Event\EmailConfirmed;
use App\Identity\Domain\Event\PasswordChanged;
use App\Identity\Domain\Event\UserDeleted;
use App\Identity\Domain\Event\UserRegistered;
use App\Identity\Domain\Exception\AccountBlocked;
use App\Identity\Domain\Exception\AccountNotActive;
use App\Identity\Domain\Handle;
use App\Identity\Domain\HashedPassword;
use App\Identity\Domain\Role;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Identity\Domain\UserStatus;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-01-01 10:00:00');
    }

    private function register(): User
    {
        return User::register(
            UserId::generate(),
            Email::fromString('jean@exemple.fr'),
            DisplayName::fromString('Jean'),
            Handle::fromString('jean'),
            HashedPassword::fromString('hash-1'),
            CardLanguage::French,
            $this->now,
        );
    }

    public function test_registered_user_is_pending_with_user_role_and_records_event(): void
    {
        $user = $this->register();

        self::assertSame(UserStatus::Pending, $user->status());
        self::assertSame([Role::User], $user->roles());
        self::assertFalse($user->isAdmin());
        self::assertSame('jean@exemple.fr', $user->email()->toString());
        self::assertSame('Jean', $user->displayName()->toString());
        self::assertSame('jean', $user->handle()->toString());
        self::assertFalse($user->isProfilePublic());
        self::assertSame('hash-1', $user->passwordHash()->toString());
        self::assertSame(CardLanguage::French, $user->cardLanguage());
        self::assertSame($this->now, $user->createdAt());
        self::assertNull($user->confirmedAt());
        self::assertNull($user->lastLoginAt());

        $events = $user->pullEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(UserRegistered::class, $events[0]);
        self::assertTrue($events[0]->userId->equals($user->id()));
        self::assertSame('jean@exemple.fr', $events[0]->email->toString());
        self::assertSame($this->now, $events[0]->occurredAt());
    }

    public function test_confirm_email_activates_and_is_idempotent(): void
    {
        $user = $this->register();
        $user->pullEvents();
        $later = $this->now->modify('+1 hour');

        $user->confirmEmail($later);
        $user->confirmEmail($later->modify('+1 hour'));

        self::assertSame(UserStatus::Active, $user->status());
        self::assertSame($later, $user->confirmedAt());
        $events = $user->pullEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(EmailConfirmed::class, $events[0]);
        self::assertTrue($events[0]->userId->equals($user->id()));
        self::assertSame($later, $events[0]->occurredAt());
    }

    public function test_blocked_user_cannot_confirm_email(): void
    {
        $user = $this->register();
        $user->block();

        $this->expectException(AccountBlocked::class);

        $user->confirmEmail($this->now);
    }

    public function test_change_password_records_password_changed(): void
    {
        $user = $this->register();
        $user->pullEvents();
        $later = $this->now->modify('+1 day');

        $user->changePassword(HashedPassword::fromString('hash-2'), $later);

        self::assertSame('hash-2', $user->passwordHash()->toString());
        $events = $user->pullEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(PasswordChanged::class, $events[0]);
        self::assertTrue($events[0]->userId->equals($user->id()));
        self::assertSame($later, $events[0]->occurredAt());
    }

    public function test_mark_deleted_records_user_deleted_with_user_id(): void
    {
        $user = $this->register();
        $user->pullEvents();
        $later = $this->now->modify('+2 days');

        $user->markDeleted($later);

        $events = $user->pullEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(UserDeleted::class, $events[0]);
        self::assertTrue($events[0]->userId->equals($user->id()));
        self::assertSame($later, $events[0]->occurredAt());
    }

    public function test_rename_and_change_card_language(): void
    {
        $user = $this->register();

        $user->rename(DisplayName::fromString('Jeanne'));
        $user->changeCardLanguage(CardLanguage::German);

        self::assertSame('Jeanne', $user->displayName()->toString());
        self::assertSame(CardLanguage::German, $user->cardLanguage());
    }

    public function test_grant_and_revoke_admin(): void
    {
        $user = $this->register();
        $user->confirmEmail($this->now);

        $user->grantAdmin();
        $user->grantAdmin();
        self::assertTrue($user->isAdmin());
        self::assertSame([Role::User, Role::Admin], $user->roles());

        $user->revokeAdmin();
        self::assertFalse($user->isAdmin());
        self::assertSame([Role::User], $user->roles());
    }

    public function test_a_pending_account_cannot_become_admin(): void
    {
        $user = $this->register();

        try {
            $user->grantAdmin();
            self::fail('expected AccountNotActive');
        } catch (AccountNotActive) {
        }

        self::assertFalse($user->isAdmin());
    }

    public function test_a_blocked_account_cannot_become_admin(): void
    {
        $user = $this->register();
        $user->confirmEmail($this->now);
        $user->block();

        $this->expectException(AccountNotActive::class);

        $user->grantAdmin();
    }

    public function test_a_blocked_admin_keeps_the_role_and_can_lose_it(): void
    {
        $user = $this->register();
        $user->confirmEmail($this->now);
        $user->grantAdmin();
        $user->block();

        self::assertTrue($user->isAdmin());
        $user->revokeAdmin();
        self::assertFalse($user->isAdmin());
    }

    public function test_is_active_admin_requires_admin_role_and_active_status(): void
    {
        $user = $this->register();
        self::assertFalse($user->isActiveAdmin(), 'pending member');

        $user->confirmEmail($this->now);
        self::assertFalse($user->isActiveAdmin(), 'active member');
        $user->grantAdmin();
        self::assertTrue($user->isActiveAdmin());

        $user->block();
        self::assertFalse($user->isActiveAdmin(), 'blocked');

        $user->unblock();
        self::assertTrue($user->isActiveAdmin());

        $user->revokeAdmin();
        self::assertFalse($user->isActiveAdmin(), 'not admin');
    }

    public function test_block_and_unblock_restore_the_previous_state(): void
    {
        $confirmed = $this->register();
        $confirmed->confirmEmail($this->now);
        $confirmed->block();
        self::assertSame(UserStatus::Blocked, $confirmed->status());
        $confirmed->unblock();
        self::assertSame(UserStatus::Active, $confirmed->status());

        $pending = $this->register();
        $pending->block();
        $pending->unblock();
        self::assertSame(UserStatus::Pending, $pending->status());
    }

    public function test_unblock_does_nothing_on_a_user_who_is_not_blocked(): void
    {
        $user = $this->register();

        $user->unblock();
        self::assertSame(UserStatus::Pending, $user->status());

        $user->confirmEmail($this->now);
        $user->unblock();
        self::assertSame(UserStatus::Active, $user->status());
    }

    public function test_record_login(): void
    {
        $user = $this->register();
        $later = $this->now->modify('+3 hours');

        $user->recordLogin($later);

        self::assertSame($later, $user->lastLoginAt());
    }

    public function test_change_handle(): void
    {
        $user = $this->register();

        $user->changeHandle(Handle::fromString('jean-2'));

        self::assertSame('jean-2', $user->handle()->toString());
    }

    public function test_profile_can_be_made_public_then_private_again(): void
    {
        $user = $this->register();

        $user->makeProfilePublic();
        self::assertTrue($user->isProfilePublic());
        $user->makeProfilePublic();
        self::assertTrue($user->isProfilePublic());

        $user->makeProfilePrivate();
        self::assertFalse($user->isProfilePublic());
    }
}
