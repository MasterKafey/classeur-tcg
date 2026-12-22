<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

use App\Pricing\Application\Exception\InvalidDays;
use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Pricing\Domain\Port\PriceRepository;
use App\Shared\Application\QueryHandler;
use App\Shared\Domain\Clock;

/**
 * The price history of a printing over the last days, its latest price (possibly older than the window) and the
 * origin of its mapping. An unpriced or unknown printing is a normal case: everything is empty.
 */
final readonly class GetPrintingPriceHistoryHandler implements QueryHandler
{
    public const int MIN_DAYS = 7;
    public const int MAX_DAYS = 730;

    public function __construct(
        private PriceRepository $prices,
        private PriceMappingRepository $mappings,
        private Clock $clock,
    ) {
    }

    /**
     * @throws InvalidDays days outside 7..730
     */
    public function __invoke(GetPrintingPriceHistory $query): PrintingPriceHistory
    {
        if ($query->days < self::MIN_DAYS || $query->days > self::MAX_DAYS) {
            throw new InvalidDays();
        }

        $since = $this->clock->now()->modify('-'.$query->days.' days');
        $latest = $this->prices->latestFor([$query->printingId])[strtolower($query->printingId)] ?? null;

        return new PrintingPriceHistory(
            null === $latest ? null : PriceView::fromDailyPrice($latest),
            array_map(PriceView::fromDailyPrice(...), $this->prices->historyOf($query->printingId, $since)),
            $this->mappings->ofPrinting($query->printingId)?->origin()->value,
        );
    }
}
