<?php

declare(strict_types=1);

namespace App\Tests\Pricing\InMemory;

use App\Pricing\Domain\MappingOrigin;
use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Pricing\Domain\PriceMapping;

final class InMemoryPriceMappingRepository implements PriceMappingRepository
{
    /** @var array<string, PriceMapping> */
    private array $mappings = [];

    #[\Override]
    public function ofSet(string $setId): array
    {
        return $this->ofSets([$setId]);
    }

    #[\Override]
    public function ofSets(array $setIds): array
    {
        $setIds = array_map(strtolower(...), $setIds);

        return array_values(array_filter(
            $this->mappings,
            static fn (PriceMapping $mapping): bool => \in_array($mapping->setId(), $setIds, true),
        ));
    }

    #[\Override]
    public function ofPrinting(string $printingId): ?PriceMapping
    {
        return $this->mappings[strtolower($printingId)] ?? null;
    }

    #[\Override]
    public function mappedAmong(array $printingIds): array
    {
        $mapped = [];
        foreach ($printingIds as $printingId) {
            $printingId = strtolower($printingId);
            if (isset($this->mappings[$printingId])) {
                $mapped[$printingId] = $printingId;
            }
        }

        return array_values($mapped);
    }

    #[\Override]
    public function replaceComputed(string $setId, array $mappings): void
    {
        $setId = strtolower($setId);
        $this->mappings = array_filter(
            $this->mappings,
            static fn (PriceMapping $mapping): bool => $mapping->setId() !== $setId || MappingOrigin::Manual === $mapping->origin(),
        );
        foreach ($mappings as $mapping) {
            $this->mappings[$mapping->printingId()] ??= $mapping;
        }
    }

    #[\Override]
    public function saveManual(PriceMapping $mapping): void
    {
        // Whatever the origin it carries, it is stored as manual (as the DBAL adapter does).
        $this->mappings[$mapping->printingId()] = new PriceMapping(
            $mapping->printingId(),
            $mapping->setId(),
            $mapping->game(),
            $mapping->productId(),
            $mapping->variant(),
            MappingOrigin::Manual,
            $mapping->mappedAt(),
        );
    }

    #[\Override]
    public function removeManual(string $printingId): void
    {
        $printingId = strtolower($printingId);
        if (MappingOrigin::Manual === ($this->mappings[$printingId] ?? null)?->origin()) {
            unset($this->mappings[$printingId]);
        }
    }
}
