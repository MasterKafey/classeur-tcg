<?php

declare(strict_types=1);

namespace App\Tests\Collection\InMemory;

use App\Collection\Domain\FollowedSet;
use App\Collection\Domain\Port\FollowedSetRepository;

final class InMemoryFollowedSetRepository implements FollowedSetRepository
{
    /** @var array<string, FollowedSet> */
    private array $followed = [];

    #[\Override]
    public function add(FollowedSet $followedSet): void
    {
        $this->followed[$followedSet->userId().'|'.$followedSet->setId()] ??= $followedSet;
    }

    #[\Override]
    public function remove(string $userId, string $setId): void
    {
        unset($this->followed[$userId.'|'.$setId]);
    }

    #[\Override]
    public function removeAllForUser(string $userId): void
    {
        $this->followed = array_filter($this->followed, static fn (FollowedSet $followed): bool => $followed->userId() !== $userId);
    }

    #[\Override]
    public function isFollowed(string $userId, string $setId): bool
    {
        return isset($this->followed[$userId.'|'.$setId]);
    }

    #[\Override]
    public function countForUser(string $userId): int
    {
        return \count($this->listForUser($userId));
    }

    #[\Override]
    public function listForUser(string $userId): array
    {
        return array_values(array_filter($this->followed, static fn (FollowedSet $followed): bool => $followed->userId() === $userId));
    }
}
