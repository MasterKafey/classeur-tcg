<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Collection\Domain\Port\HoldingRepository;
use App\Pricing\Application\Query\GetLatestPrices;
use App\Pricing\Application\Query\PriceView;
use App\Shared\Application\QueryBus;
use App\Shared\Application\QueryHandler;

/**
 * Σ quantity x reference of the latest price, over every holding above 0. A price does not tell the language
 * apart, so the languages of a printing are added. A printing without a reference price is worth 0 and its
 * copies are counted as unpriced.
 */
final readonly class GetCollectionValueHandler implements QueryHandler
{
    public function __construct(
        private HoldingRepository $holdings,
        private QueryBus $queries,
    ) {
    }

    public function __invoke(GetCollectionValue $query): CollectionValueView
    {
        $held = $this->holdings->quantitiesByPrinting($query->userId, null);
        if ([] === $held) {
            return new CollectionValueView(null, 0, 0, 0, []);
        }

        /** @var array<string, PriceView> $prices */
        $prices = $this->queries->ask(new GetLatestPrices(array_keys($held)));

        $priceDate = null;
        $bySet = [];
        foreach ($held as $printingId => $holding) {
            $reference = ($prices[$printingId] ?? null)?->reference;
            $set = $bySet[$holding['setId']] ?? ['value' => 0, 'priced' => 0, 'unpriced' => 0];
            if (null === $reference) {
                $set['unpriced'] += $holding['quantity'];
            } else {
                $set['value'] += $holding['quantity'] * $reference;
                $set['priced'] += $holding['quantity'];
                $priceDate = max($priceDate, $prices[$printingId]->date);
            }
            $bySet[$holding['setId']] = $set;
        }
        ksort($bySet);

        $sets = [];
        foreach ($bySet as $setId => $set) {
            $sets[] = new SetValueView($setId, $set['value'], $set['priced'], $set['unpriced']);
        }

        return new CollectionValueView(
            $priceDate,
            array_sum(array_map(static fn (SetValueView $set): int => $set->valueCents, $sets)),
            array_sum(array_map(static fn (SetValueView $set): int => $set->pricedCopies, $sets)),
            array_sum(array_map(static fn (SetValueView $set): int => $set->unpricedCopies, $sets)),
            $sets,
        );
    }
}
