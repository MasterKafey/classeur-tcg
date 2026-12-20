<?php

declare(strict_types=1);

namespace App\Tests\Collection;

use App\Pricing\Application\Query\GetLatestPrices;
use App\Pricing\Application\Query\GetValueHistory;
use App\Pricing\Application\Query\PriceView;
use App\Pricing\Application\Query\ValuePoint;
use App\Shared\Application\QueryBus;

/**
 * Answers the Pricing queries the Collection application uses:
 * - GetLatestPrices: the registered price of each printing asked, unpriced ones absent;
 * - GetValueHistory: the registered points, whatever is asked.
 * Every query asked is kept in $asked.
 */
final class StubPricingQueryBus implements QueryBus
{
    /** @var list<object> */
    public array $asked = [];

    /** @var array<string, PriceView> by printing id */
    private array $prices = [];

    /** @var list<ValuePoint> */
    private array $points = [];

    public function addPrice(string $printingId, PriceView $price): void
    {
        $this->prices[$printingId] = $price;
    }

    /**
     * @param list<ValuePoint> $points
     */
    public function willAnswerHistory(array $points): void
    {
        $this->points = $points;
    }

    public function ask(object $query): mixed
    {
        $this->asked[] = $query;

        if ($query instanceof GetLatestPrices) {
            $found = [];
            foreach ($query->printingIds as $id) {
                if (isset($this->prices[$id])) {
                    $found[$id] = $this->prices[$id];
                }
            }

            return $found;
        }

        \assert($query instanceof GetValueHistory);

        return $this->points;
    }
}
