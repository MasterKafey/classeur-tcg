<?php

declare(strict_types=1);

namespace App\Collection\Domain;

/**
 * A set a user follows. Both identifiers are opaque UUID strings: the user belongs to Identity and the set
 * to Catalog, so the Collection context holds no foreign key and no reference to their internals.
 */
final readonly class FollowedSet
{
    private string $userId;
    private string $setId;

    public function __construct(
        string $userId,
        string $setId,
        private \DateTimeImmutable $followedAt,
    ) {
        $this->userId = $userId;
        $this->setId = strtolower($setId);
    }

    public function userId(): string
    {
        return $this->userId;
    }

    public function setId(): string
    {
        return $this->setId;
    }

    public function followedAt(): \DateTimeImmutable
    {
        return $this->followedAt;
    }
}
