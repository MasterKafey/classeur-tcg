<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Port;

use App\Pricing\Domain\DailyPrice;

interface PriceRepository
{
    /**
     * Inserts the prices, or replaces the existing price of the same printing and day.
     *
     * @param list<DailyPrice> $prices
     */
    public function upsertMany(array $prices): void;

    /**
     * Inserts only the prices whose printing and day have none yet: an existing price is never replaced. When the
     * list holds the same printing and day twice, the first one wins.
     *
     * @param list<DailyPrice> $prices
     *
     * @return int the number of prices inserted
     */
    public function insertMissing(array $prices): int;

    /**
     * Whether at least one of these printings has a price on that day (the time of the date is ignored).
     *
     * @param list<string> $printingIds
     */
    public function hasPriceOn(array $printingIds, \DateTimeImmutable $date): bool;

    /**
     * @param list<string> $printingIds
     *
     * @return array<string, DailyPrice> printing identifier => its most recent price; unpriced printings are absent
     */
    public function latestFor(array $printingIds): array;

    /**
     * @return list<DailyPrice> the printing's prices from that day on, by ascending date
     */
    public function historyOf(string $printingId, \DateTimeImmutable $since): array;

    /**
     * Day by day, Σ quantity × reference price of each printing's most recent price at or before that day (the last
     * known price is carried forward, seeded by the latest one before $since). A printing without any price yet on
     * that day, or whose most recent price has no reference, does not count. The days listed are those on which at
     * least one of the printings has a reference price at or after $since.
     *
     * @param array<string, int> $quantities printing identifier => quantity
     *
     * @return list<array{date: string, valueCents: int}> by ascending date, date as YYYY-MM-DD
     */
    public function valueHistory(array $quantities, \DateTimeImmutable $since): array;
}
