<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Pricing\Domain\Port\PriceRepository;
use App\Shared\Application\QueryHandler;

/**
 * The most recent price of each printing; a printing without price, or without a current mapping (its old
 * prices no longer describe it), is absent — as in GetSetPrices.
 */
final readonly class GetLatestPricesHandler implements QueryHandler
{
    public function __construct(
        private PriceMappingRepository $mappings,
        private PriceRepository $prices,
    ) {
    }

    /**
     * @return array<string, PriceView>
     */
    public function __invoke(GetLatestPrices $query): array
    {
        return array_map(PriceView::fromDailyPrice(...), $this->prices->latestFor($this->mappings->mappedAmong($query->printingIds)));
    }
}
