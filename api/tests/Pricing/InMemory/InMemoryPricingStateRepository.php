<?php

declare(strict_types=1);

namespace App\Tests\Pricing\InMemory;

use App\Pricing\Domain\Port\PricingStateRepository;

final class InMemoryPricingStateRepository implements PricingStateRepository
{
    /** @var array<string, \DateTimeImmutable> */
    private array $loadedAt = [];

    #[\Override]
    public function productsLoadedAt(string $game): ?\DateTimeImmutable
    {
        return $this->loadedAt[$game] ?? null;
    }

    #[\Override]
    public function markProductsLoaded(string $game, \DateTimeImmutable $at): void
    {
        $this->loadedAt[$game] = $at;
    }
}
