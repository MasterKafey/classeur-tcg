<?php

declare(strict_types=1);

namespace App\Tests\Identity\InMemory;

use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\EmailAlreadyUsed;
use App\Identity\Domain\Exception\HandleAlreadyUsed;
use App\Identity\Domain\Exception\UserNotFound;
use App\Identity\Domain\Handle;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Identity\Domain\UserStatus;

final class InMemoryUserRepository implements UserRepository
{
    /** @var array<string, User> */
    private array $users = [];

    public function save(User $user): void
    {
        foreach ($this->users as $other) {
            if (!$other->id()->equals($user->id()) && $other->email()->equals($user->email())) {
                throw new EmailAlreadyUsed();
            }
            if (!$other->id()->equals($user->id()) && $other->handle()->equals($user->handle())) {
                throw new HandleAlreadyUsed();
            }
        }

        $this->users[$user->id()->toString()] = $user;
    }

    public function get(UserId $id): User
    {
        return $this->users[$id->toString()] ?? throw new UserNotFound();
    }

    public function getFresh(UserId $id): User
    {
        return $this->get($id);
    }

    public function findByEmail(Email $email): ?User
    {
        foreach ($this->users as $user) {
            if ($user->email()->equals($email)) {
                return $user;
            }
        }

        return null;
    }

    public function findByHandle(Handle $handle): ?User
    {
        foreach ($this->users as $user) {
            if ($user->handle()->equals($handle)) {
                return $user;
            }
        }

        return null;
    }

    public function handleExists(Handle $handle): bool
    {
        return null !== $this->findByHandle($handle);
    }

    public function takenHandlesWithPrefix(string $prefix): array
    {
        $taken = [];
        foreach ($this->users as $user) {
            if (str_starts_with($user->handle()->toString(), $prefix)) {
                $taken[] = $user->handle()->toString();
            }
        }

        return $taken;
    }

    public function remove(User $user): void
    {
        unset($this->users[$user->id()->toString()]);
    }

    public function findPendingCreatedBefore(\DateTimeImmutable $limit): array
    {
        $pending = array_values(array_filter(
            $this->users,
            static fn (User $user): bool => UserStatus::Pending === $user->status() && $user->createdAt() < $limit,
        ));
        usort($pending, static fn (User $a, User $b): int => $a->createdAt() <=> $b->createdAt());

        return $pending;
    }

    public function countActiveAdmins(): int
    {
        return \count(array_filter($this->users, static fn (User $user): bool => $user->isActiveAdmin()));
    }

    public function search(string $q, int $page, int $perPage): array
    {
        $needle = mb_strtolower(trim($q));
        $matches = array_values(array_filter(
            $this->users,
            static fn (User $user): bool => '' === $needle
                || str_contains($user->email()->toString(), $needle)
                || str_contains(mb_strtolower($user->displayName()->toString()), $needle),
        ));

        return [
            'items' => \array_slice($matches, ($page - 1) * $perPage, $perPage),
            'total' => \count($matches),
        ];
    }
}
