<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use App\Identity\Domain\Event\EmailConfirmed;
use App\Identity\Domain\Event\PasswordChanged;
use App\Identity\Domain\Event\UserDeleted;
use App\Identity\Domain\Event\UserRegistered;
use App\Identity\Domain\Exception\AccountBlocked;
use App\Identity\Domain\Exception\AccountNotActive;
use App\Shared\Domain\AggregateRoot;

final class User extends AggregateRoot
{
    private UserStatus $status = UserStatus::Pending;

    private bool $admin = false;

    private bool $profilePublic = false;

    private ?\DateTimeImmutable $confirmedAt = null;

    private ?\DateTimeImmutable $lastLoginAt = null;

    private function __construct(
        private readonly UserId $id,
        private Email $email,
        private DisplayName $displayName,
        private Handle $handle,
        private HashedPassword $passwordHash,
        private CardLanguage $cardLanguage,
        private readonly \DateTimeImmutable $createdAt,
    ) {
    }

    public static function register(
        UserId $id,
        Email $email,
        DisplayName $displayName,
        Handle $handle,
        HashedPassword $passwordHash,
        CardLanguage $cardLanguage,
        \DateTimeImmutable $now,
    ): self {
        $user = new self($id, $email, $displayName, $handle, $passwordHash, $cardLanguage, $now);
        $user->record(new UserRegistered($id, $email, $now));

        return $user;
    }

    public function confirmEmail(\DateTimeImmutable $now): void
    {
        if (UserStatus::Blocked === $this->status) {
            throw new AccountBlocked();
        }

        if (UserStatus::Active === $this->status) {
            return;
        }

        $this->status = UserStatus::Active;
        $this->confirmedAt = $now;
        $this->record(new EmailConfirmed($this->id, $now));
    }

    public function changePassword(HashedPassword $passwordHash, \DateTimeImmutable $now): void
    {
        $this->passwordHash = $passwordHash;
        $this->record(new PasswordChanged($this->id, $now));
    }

    public function rename(DisplayName $displayName): void
    {
        $this->displayName = $displayName;
    }

    public function changeHandle(Handle $handle): void
    {
        $this->handle = $handle;
    }

    public function makeProfilePublic(): void
    {
        $this->profilePublic = true;
    }

    public function makeProfilePrivate(): void
    {
        $this->profilePublic = false;
    }

    public function changeCardLanguage(CardLanguage $cardLanguage): void
    {
        $this->cardLanguage = $cardLanguage;
    }

    public function grantAdmin(): void
    {
        if (UserStatus::Active !== $this->status) {
            throw new AccountNotActive();
        }

        $this->admin = true;
    }

    public function revokeAdmin(): void
    {
        $this->admin = false;
    }

    public function block(): void
    {
        $this->status = UserStatus::Blocked;
    }

    public function unblock(): void
    {
        $this->status = null === $this->confirmedAt ? UserStatus::Pending : UserStatus::Active;
    }

    public function recordLogin(\DateTimeImmutable $now): void
    {
        $this->lastLoginAt = $now;
    }

    public function markDeleted(\DateTimeImmutable $now): void
    {
        $this->record(new UserDeleted($this->id, $now));
    }

    public function id(): UserId
    {
        return $this->id;
    }

    public function email(): Email
    {
        return $this->email;
    }

    public function displayName(): DisplayName
    {
        return $this->displayName;
    }

    public function handle(): Handle
    {
        return $this->handle;
    }

    public function isProfilePublic(): bool
    {
        return $this->profilePublic;
    }

    public function passwordHash(): HashedPassword
    {
        return $this->passwordHash;
    }

    /**
     * @return list<Role>
     */
    public function roles(): array
    {
        return $this->admin ? [Role::User, Role::Admin] : [Role::User];
    }

    public function status(): UserStatus
    {
        return $this->status;
    }

    public function cardLanguage(): CardLanguage
    {
        return $this->cardLanguage;
    }

    public function isAdmin(): bool
    {
        return $this->admin;
    }

    public function isActiveAdmin(): bool
    {
        return $this->admin && UserStatus::Active === $this->status;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function confirmedAt(): ?\DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    public function lastLoginAt(): ?\DateTimeImmutable
    {
        return $this->lastLoginAt;
    }
}
