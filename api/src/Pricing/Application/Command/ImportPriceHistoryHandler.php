<?php

declare(strict_types=1);

namespace App\Pricing\Application\Command;

use App\Pricing\Domain\DailyPrice;
use App\Pricing\Domain\Port\PriceRepository;
use App\Pricing\Domain\Price;
use App\Shared\Application\CommandHandler;

/**
 * Adds the history of prices without replacing any: a printing already priced on that day keeps its price, and
 * the row is counted skipped. Replaying the import inserts nothing.
 */
final readonly class ImportPriceHistoryHandler implements CommandHandler
{
    public function __construct(private PriceRepository $prices)
    {
    }

    /**
     * @throws \InvalidArgumentException for a date that is not Y-m-d
     */
    public function __invoke(ImportPriceHistory $command): ImportPriceHistoryResult
    {
        $prices = array_map(
            static fn (array $row): DailyPrice => new DailyPrice(
                $row['printingId'],
                \DateTimeImmutable::createFromFormat('!Y-m-d', $row['date'])
                    ?: throw new \InvalidArgumentException(\sprintf('A price date is Y-m-d, "%s" given.', $row['date'])),
                Price::fromEuros($row['avg'], $row['low'], $row['trend'], $row['avg1'], $row['avg7'], $row['avg30']),
            ),
            $command->rows,
        );
        $inserted = [] === $prices ? 0 : $this->prices->insertMissing($prices);

        return new ImportPriceHistoryResult($inserted, \count($prices) - $inserted);
    }
}
