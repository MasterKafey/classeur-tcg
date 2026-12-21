<?php

declare(strict_types=1);

namespace App\Tests\Catalog\InMemory;

/**
 * The demand rows, shared by InMemorySetRepository (tracked sets) and InMemorySetDemandRepository.
 */
final class InMemorySetDemandStore
{
    /** @var array<string, true> keyed by "<user>|<set>" */
    private array $rows = [];

    public function add(string $userId, string $setId): void
    {
        $this->rows[$userId.'|'.$setId] = true;
    }

    public function remove(string $userId, string $setId): void
    {
        unset($this->rows[$userId.'|'.$setId]);
    }

    public function removeAllForUser(string $userId): void
    {
        foreach (array_keys($this->rows) as $key) {
            if (str_starts_with($key, $userId.'|')) {
                unset($this->rows[$key]);
            }
        }
    }

    public function countFor(string $setId): int
    {
        return \count(array_filter(array_keys($this->rows), static fn (string $key): bool => str_ends_with($key, '|'.$setId)));
    }

    public function hasDemand(string $setId): bool
    {
        foreach (array_keys($this->rows) as $key) {
            if (str_ends_with($key, '|'.$setId)) {
                return true;
            }
        }

        return false;
    }
}
