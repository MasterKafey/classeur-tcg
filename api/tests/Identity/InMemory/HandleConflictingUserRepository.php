<?php

declare(strict_types=1);

namespace App\Tests\Identity\InMemory;

use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\HandleAlreadyUsed;
use App\Identity\Domain\Handle;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;

/**
 * Simulates registrations that keep losing the race: every handle matching $losing is taken by someone else
 * between the lookup and the insert, so its save fails.
 */
final class HandleConflictingUserRepository implements UserRepository
{
    /**
     * @param non-empty-string $losing regular expression of the handles that are always taken
     */
    public function __construct(
        private readonly UserRepository $inner,
        private readonly string $losing,
    ) {
    }

    public function save(User $user): void
    {
        if (1 === preg_match($this->losing, $user->handle()->toString())) {
            throw new HandleAlreadyUsed();
        }

        $this->inner->save($user);
    }

    public function get(UserId $id): User
    {
        return $this->inner->get($id);
    }

    public function getFresh(UserId $id): User
    {
        return $this->inner->getFresh($id);
    }

    public function findByEmail(Email $email): ?User
    {
        return $this->inner->findByEmail($email);
    }

    public function findByHandle(Handle $handle): ?User
    {
        return $this->inner->findByHandle($handle);
    }

    public function handleExists(Handle $handle): bool
    {
        return $this->inner->handleExists($handle);
    }

    public function takenHandlesWithPrefix(string $prefix): array
    {
        return $this->inner->takenHandlesWithPrefix($prefix);
    }

    public function remove(User $user): void
    {
        $this->inner->remove($user);
    }

    public function findPendingCreatedBefore(\DateTimeImmutable $limit): array
    {
        return $this->inner->findPendingCreatedBefore($limit);
    }

    public function countActiveAdmins(): int
    {
        return $this->inner->countActiveAdmins();
    }

    public function search(string $q, int $page, int $perPage): array
    {
        return $this->inner->search($q, $page, $perPage);
    }
}
