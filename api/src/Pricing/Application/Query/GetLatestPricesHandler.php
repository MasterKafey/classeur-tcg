<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

use App\Pricing\Domain\Port\PriceRepository;
use App\Shared\Application\QueryHandler;

/**
 * The most recent price of each printing; a printing without price is absent.
 */
final readonly class GetLatestPricesHandler implements QueryHandler
{
    public function __construct(private PriceRepository $prices)
    {
    }

    /**
     * @return array<string, PriceView>
     */
    public function __invoke(GetLatestPrices $query): array
    {
        return array_map(PriceView::fromDailyPrice(...), $this->prices->latestFor($query->printingIds));
    }
}
