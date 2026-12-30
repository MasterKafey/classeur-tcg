<?php

declare(strict_types=1);

namespace App\Tests\Pricing;

use App\Catalog\Application\Query\GetPrintings;
use App\Catalog\Application\Query\GetSetPrintings;
use App\Catalog\Application\Query\GetSetSummaries;
use App\Catalog\Application\Query\ListPricedSets;
use App\Catalog\Application\Query\PricedSetView;
use App\Catalog\Application\Query\PrintingView;
use App\Catalog\Application\Query\SetSummary;
use App\Shared\Application\QueryBus;

/**
 * Answers the Catalog contract queries used by Pricing from a fixed catalogue.
 */
final class StubPricingCatalog implements QueryBus
{
    /** @var list<PricedSetView> */
    private array $pricedSets = [];
    /** @var array<string, list<PrintingView>> set id => printings */
    private array $printings = [];
    /** @var array<string, string> set id => game */
    private array $games = [];

    /**
     * @param bool        $priced whether the set is followed and ready (listed by ListPricedSets)
     * @param string|null $region region of a set added on demand (JP...)
     */
    public function addSet(string $setId, string $game = 'yugioh', bool $priced = true, ?string $region = null): self
    {
        if ($priced) {
            $this->pricedSets[] = new PricedSetView($setId, $game, 'SET', $region);
        }
        $this->printings[$setId] ??= [];
        $this->games[$setId] = $game;

        return $this;
    }

    public function addPrinting(string $setId, string $printingId, string $cardId, ?string $englishName, string $rarityCode = 'C', int $raritySortOrder = 10, string $finish = 'normal', string $game = 'yugioh', string $number = '001', ?int $cardmarketId = null): self
    {
        $names = ['fr' => 'Nom FR'];
        if (null !== $englishName) {
            $names['en'] = $englishName;
        }
        $this->printings[$setId][] = new PrintingView($printingId, $cardId, $setId, $game, 'SET', 'Set', $number, $names, $rarityCode, $rarityCode, $rarityCode, $finish, $raritySortOrder, $cardmarketId);

        return $this;
    }

    public function changeCardmarketId(string $printingId, ?int $cardmarketId): self
    {
        foreach ($this->printings as $setId => $printings) {
            $this->printings[$setId] = array_map(
                static fn (PrintingView $view): PrintingView => $view->printingId !== $printingId ? $view : new PrintingView($view->printingId, $view->cardId, $view->setId, $view->game, $view->setCode, $view->setName, $view->number, $view->cardNames, $view->rarityCode, $view->rarityLabel, $view->rarityShortLabel, $view->finish, $view->raritySortOrder, $cardmarketId),
                $printings,
            );
        }

        return $this;
    }

    public function ask(object $query): mixed
    {
        return match (true) {
            $query instanceof ListPricedSets => array_values(array_filter(
                $this->pricedSets,
                static fn (PricedSetView $set): bool => null === $query->game || $set->game === $query->game,
            )),
            $query instanceof GetSetPrintings => $this->printings[$query->setId] ?? [],
            $query instanceof GetPrintings => $this->printingsById($query->printingIds),
            $query instanceof GetSetSummaries => array_values(array_map(
                fn (string $id): SetSummary => new SetSummary($id, $this->games[$id] ?? 'yugioh', 'SET', 'Set', null, 1, 'ready'),
                array_filter($query->setIds, fn (string $id): bool => isset($this->printings[$id])),
            )),
            default => throw new \LogicException('Unexpected query '.$query::class),
        };
    }

    /**
     * @param list<string> $ids
     *
     * @return list<PrintingView>
     */
    private function printingsById(array $ids): array
    {
        $found = [];
        foreach ($this->printings as $printings) {
            foreach ($printings as $printing) {
                if (\in_array($printing->printingId, $ids, true)) {
                    $found[] = $printing;
                }
            }
        }

        return $found;
    }
}
