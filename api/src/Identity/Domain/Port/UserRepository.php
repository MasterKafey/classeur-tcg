<?php

declare(strict_types=1);

namespace App\Identity\Domain\Port;

use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\EmailAlreadyUsed;
use App\Identity\Domain\Exception\HandleAlreadyUsed;
use App\Identity\Domain\Exception\UserNotFound;
use App\Identity\Domain\Handle;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;

interface UserRepository
{
    /**
     * @throws EmailAlreadyUsed  when another user already has this email
     * @throws HandleAlreadyUsed when another user already has this handle
     */
    public function save(User $user): void;

    /**
     * @throws UserNotFound
     */
    public function get(UserId $id): User;

    /**
     * Like get(), but the state is read again from the store, whatever an earlier read cached.
     * Needed by check-then-act rules evaluated under a lock.
     *
     * @throws UserNotFound
     */
    public function getFresh(UserId $id): User;

    public function findByEmail(Email $email): ?User;

    public function findByHandle(Handle $handle): ?User;

    public function handleExists(Handle $handle): bool;

    /**
     * The handles in use that start with $prefix, taken literally (no wildcard), in any order: one read to find
     * a free handle among the candidates of a base.
     *
     * @return list<string>
     */
    public function takenHandlesWithPrefix(string $prefix): array;

    public function remove(User $user): void;

    /**
     * Accounts never confirmed (status pending) created strictly before $limit, oldest first.
     *
     * @return list<User>
     */
    public function findPendingCreatedBefore(\DateTimeImmutable $limit): array;

    /**
     * Number of administrators whose account is active (blocked ones are ignored).
     */
    public function countActiveAdmins(): int;

    /**
     * @param positive-int $page    1-based page number
     * @param positive-int $perPage
     *
     * @return array{items: list<User>, total: int}
     */
    public function search(string $q, int $page, int $perPage): array;
}
