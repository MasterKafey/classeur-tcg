<?php

declare(strict_types=1);

namespace App\Collection\Domain\Port;

use App\Collection\Domain\FollowedSet;

interface FollowedSetRepository
{
    /**
     * Idempotent: a set already followed by the user keeps its first date.
     */
    public function add(FollowedSet $followedSet): void;

    /**
     * Idempotent.
     */
    public function remove(string $userId, string $setId): void;

    /**
     * Idempotent.
     */
    public function removeAllForUser(string $userId): void;

    public function isFollowed(string $userId, string $setId): bool;

    public function countForUser(string $userId): int;

    /**
     * @return list<FollowedSet> in no particular order
     */
    public function listForUser(string $userId): array;
}
