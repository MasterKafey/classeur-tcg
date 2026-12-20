<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Pricing\Domain\Port\PriceRepository;
use App\Pricing\Domain\PriceMapping;
use App\Shared\Application\QueryHandler;

/**
 * The latest price of every priced printing of a set, and the most recent of their dates.
 */
final readonly class GetSetPricesHandler implements QueryHandler
{
    public function __construct(
        private PriceMappingRepository $mappings,
        private PriceRepository $prices,
    ) {
    }

    public function __invoke(GetSetPrices $query): SetPrices
    {
        $ids = array_map(
            static fn (PriceMapping $mapping): string => $mapping->printingId(),
            $this->mappings->ofSet($query->setId),
        );

        $views = array_map(PriceView::fromDailyPrice(...), $this->prices->latestFor($ids));
        $dates = array_map(static fn (PriceView $view): string => $view->date, $views);

        return new SetPrices([] === $dates ? null : max($dates), $views);
    }
}
