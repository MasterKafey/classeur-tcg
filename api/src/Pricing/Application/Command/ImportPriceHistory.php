<?php

declare(strict_types=1);

namespace App\Pricing\Application\Command;

/**
 * Prices recorded elsewhere (the old site), in euros, one row per printing and day (Y-m-d). Answers an
 * ImportPriceHistoryResult.
 */
final readonly class ImportPriceHistory
{
    /**
     * @param list<array{printingId: string, setId: string, game: string, date: string, avg: float|null, low: float|null, trend: float|null, avg1: float|null, avg7: float|null, avg30: float|null}> $rows
     */
    public function __construct(public array $rows)
    {
    }
}
