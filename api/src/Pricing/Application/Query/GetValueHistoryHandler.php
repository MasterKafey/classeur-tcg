<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

use App\Pricing\Domain\Port\PriceRepository;
use App\Shared\Application\QueryHandler;

/**
 * Day by day, sum of quantity x reference price of the given holdings. The bound on the period belongs to the caller.
 */
final readonly class GetValueHistoryHandler implements QueryHandler
{
    public function __construct(private PriceRepository $prices)
    {
    }

    /**
     * @return list<ValuePoint>
     */
    public function __invoke(GetValueHistory $query): array
    {
        if ([] === $query->quantities) {
            return [];
        }

        return array_map(
            static fn (array $point): ValuePoint => new ValuePoint($point['date'], $point['valueCents']),
            $this->prices->valueHistory($query->quantities, $query->since),
        );
    }
}
