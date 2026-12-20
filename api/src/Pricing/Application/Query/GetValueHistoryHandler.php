<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Pricing\Domain\Port\PriceRepository;
use App\Shared\Application\QueryHandler;

/**
 * Day by day, sum of quantity x reference price of the given holdings. Only the printings that currently have a
 * mapping count, as in GetLatestPrices. The bound on the period belongs to the caller.
 */
final readonly class GetValueHistoryHandler implements QueryHandler
{
    public function __construct(
        private PriceMappingRepository $mappings,
        private PriceRepository $prices,
    ) {
    }

    /**
     * @return list<ValuePoint>
     */
    public function __invoke(GetValueHistory $query): array
    {
        if ([] === $query->quantities) {
            return [];
        }

        $mapped = array_flip($this->mappings->mappedAmong(array_map(strval(...), array_keys($query->quantities))));
        $quantities = [];
        foreach ($query->quantities as $printingId => $quantity) {
            $printingId = strtolower((string) $printingId);
            if (isset($mapped[$printingId])) {
                $quantities[$printingId] = ($quantities[$printingId] ?? 0) + $quantity;
            }
        }
        if ([] === $quantities) {
            return [];
        }

        return array_map(
            static fn (array $point): ValuePoint => new ValuePoint($point['date'], $point['valueCents']),
            $this->prices->valueHistory($quantities, $query->since),
        );
    }
}
