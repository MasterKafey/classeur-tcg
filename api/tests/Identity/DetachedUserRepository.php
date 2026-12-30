<?php

declare(strict_types=1);

namespace App\Tests\Identity;

use App\Identity\Domain\Email;
use App\Identity\Domain\Handle;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Tests\Identity\InMemory\InMemoryUserRepository;

/**
 * In-memory repository that hands out copies, like a database would: a change that is not saved is lost.
 */
final class DetachedUserRepository implements UserRepository
{
    private readonly InMemoryUserRepository $inner;

    public function __construct()
    {
        $this->inner = new InMemoryUserRepository();
    }

    #[\Override]
    public function save(User $user): void
    {
        $this->inner->save(clone $user);
    }

    #[\Override]
    public function get(UserId $id): User
    {
        return clone $this->inner->get($id);
    }

    #[\Override]
    public function getFresh(UserId $id): User
    {
        return $this->get($id);
    }

    #[\Override]
    public function findByEmail(Email $email): ?User
    {
        $user = $this->inner->findByEmail($email);

        return null === $user ? null : clone $user;
    }

    #[\Override]
    public function findByHandle(Handle $handle): ?User
    {
        $user = $this->inner->findByHandle($handle);

        return null === $user ? null : clone $user;
    }

    #[\Override]
    public function handleExists(Handle $handle): bool
    {
        return $this->inner->handleExists($handle);
    }

    #[\Override]
    public function takenHandlesWithPrefix(string $prefix): array
    {
        return $this->inner->takenHandlesWithPrefix($prefix);
    }

    #[\Override]
    public function remove(User $user): void
    {
        $this->inner->remove($user);
    }

    #[\Override]
    public function findPendingCreatedBefore(\DateTimeImmutable $limit): array
    {
        return array_map(static fn (User $user): User => clone $user, $this->inner->findPendingCreatedBefore($limit));
    }

    #[\Override]
    public function countActiveAdmins(): int
    {
        return $this->inner->countActiveAdmins();
    }

    #[\Override]
    public function search(string $q, int $page, int $perPage): array
    {
        $result = $this->inner->search($q, $page, $perPage);

        return ['items' => array_map(static fn (User $user): User => clone $user, $result['items']), 'total' => $result['total']];
    }
}
