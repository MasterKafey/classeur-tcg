<?php

declare(strict_types=1);

namespace App\Tests\Identity\InMemory;

use App\Identity\Domain\Email;
use App\Identity\Domain\Handle;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;

/**
 * Simulates a concurrent request: the first email lookup finds nothing, but a competitor
 * inserts the same address right after it, before our own insert.
 */
final class RacingUserRepository implements UserRepository
{
    private bool $raced = false;

    public function __construct(
        private readonly UserRepository $inner,
        private readonly User $competitor,
    ) {
    }

    public function save(User $user): void
    {
        $this->inner->save($user);
    }

    public function getFresh(UserId $id): User
    {
        return $this->inner->getFresh($id);
    }

    public function get(UserId $id): User
    {
        return $this->inner->get($id);
    }

    public function findByEmail(Email $email): ?User
    {
        if (!$this->raced) {
            $this->raced = true;
            $this->inner->save($this->competitor);

            return null;
        }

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
