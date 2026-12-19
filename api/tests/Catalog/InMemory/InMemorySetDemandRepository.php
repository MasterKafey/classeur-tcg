<?php

declare(strict_types=1);

namespace App\Tests\Catalog\InMemory;

use App\Catalog\Domain\Port\SetDemandRepository;
use App\Catalog\Domain\SetId;

final readonly class InMemorySetDemandRepository implements SetDemandRepository
{
    private InMemorySetDemandStore $store;

    public function __construct(?InMemorySetDemandStore $store = null)
    {
        $this->store = $store ?? new InMemorySetDemandStore();
    }

    #[\Override]
    public function add(string $userId, SetId $setId): void
    {
        $this->store->add($userId, $setId->toString());
    }

    #[\Override]
    public function remove(string $userId, SetId $setId): void
    {
        $this->store->remove($userId, $setId->toString());
    }

    #[\Override]
    public function removeAllForUser(string $userId): void
    {
        $this->store->removeAllForUser($userId);
    }

    #[\Override]
    public function hasDemand(SetId $setId): bool
    {
        return $this->store->hasDemand($setId->toString());
    }
}
