<?php

declare(strict_types=1);

namespace App\Pricing\Application\Command;

use App\Catalog\Application\Query\GetSetPrintings;
use App\Catalog\Application\Query\ListPricedSets;
use App\Catalog\Application\Query\PricedSetView;
use App\Catalog\Application\Query\PrintingView;
use App\Pricing\Application\Exception\PriceSourceUnavailable;
use App\Pricing\Application\Port\PriceSource;
use App\Pricing\Application\Port\PricingLogger;
use App\Pricing\Application\Port\PricingModule;
use App\Pricing\Application\Port\PricingModules;
use App\Pricing\Domain\DailyPrice;
use App\Pricing\Domain\MappingOrigin;
use App\Pricing\Domain\Matching\HeuristicExpansion;
use App\Pricing\Domain\Matching\PrintingToMatch;
use App\Pricing\Domain\Matching\ProposedMapping;
use App\Pricing\Domain\Port\MarketProductRepository;
use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Pricing\Domain\Port\PriceRepository;
use App\Pricing\Domain\Port\PricingStateRepository;
use App\Pricing\Domain\Port\SetMarketLinkRepository;
use App\Pricing\Domain\PriceMapping;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\SetMarketLink;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\QueryBus;
use App\Shared\Domain\Clock;

/**
 * 1. Product list (only when a set is targeted): reloaded when newer than the last one loaded (atomic replacement by the repository).
 * 2. Each targeted set is mapped: its heuristic links and mappings are replaced, manual ones never touched
 *    (a strategy may propose exact mappings, stored as such, without any expansion link; they are recomputed too).
 *    The versions of a separate edition of the module are matched as a group of their own (mapSet).
 * 3. The price guide is read once, keeping the products mapped in the targeted sets: one DailyPrice per mapped
 *    printing, with the fields of its variant, written by batches (idempotent upsert: no enclosing transaction).
 * 4. pricing.refreshed is logged.
 *
 * The catch-up run (skipIfPricedToday) does nothing, and logs pricing.already_priced, when a mapped printing of the
 * targeted sets already has a price of today: the morning run succeeded.
 *
 * PriceSourceUnavailable propagates (the worker retries the message); the prices already recorded stay as they
 * are, and a partial write of the same day is overwritten by the next run.
 */
final readonly class RefreshPricesHandler implements CommandHandler
{
    public const BATCH_SIZE = 1000;

    /** The key of the main group (the versions outside the separate editions). */
    private const string MAIN_GROUP = '';

    public function __construct(
        private PricingModules $modules,
        private PriceSource $source,
        private QueryBus $queries,
        private MarketProductRepository $products,
        private PricingStateRepository $state,
        private SetMarketLinkRepository $links,
        private PriceMappingRepository $mappings,
        private PriceRepository $prices,
        private PricingLogger $logger,
        private Clock $clock,
    ) {
    }

    /**
     * @throws PriceSourceUnavailable
     */
    public function __invoke(RefreshPrices $command): void
    {
        $module = $this->modules->find($command->game);
        if (null === $module) {
            $this->logger->info('pricing.game_without_module', ['game' => $command->game]);

            return;
        }

        $targeted = $this->targetedSets($module->code(), $command->setIds);
        $setIds = array_keys($targeted);
        if ($command->skipIfPricedToday && $this->pricedToday($setIds)) {
            $this->logger->info('pricing.already_priced', ['game' => $module->code(), 'date' => $this->today()->format('Y-m-d')]);

            return;
        }
        if ([] !== $setIds) {
            // Nothing followed for this game: its (possibly large) product list is not worth loading.
            $this->loadProducts($module);
        }
        $unmatchedCards = 0;
        foreach ($setIds as $setId) {
            $unmatchedCards += $this->mapSet($module, $setId, !$targeted[$setId]->isAsian());
        }

        [$date, $priced] = $this->recordPrices($module, $setIds);

        $this->logger->info('pricing.refreshed', [
            'game' => $module->code(),
            'date' => $date,
            'sets' => \count($setIds),
            'priced' => $priced,
            'unmatchedCards' => $unmatchedCards,
        ]);
    }

    /**
     * Decided from the stored prices: has any printing mapped in these sets a price of today?
     *
     * @param list<string> $setIds
     */
    private function pricedToday(array $setIds): bool
    {
        if ([] === $setIds) {
            return false;
        }
        $printingIds = array_map(
            static fn (PriceMapping $mapping): string => $mapping->printingId(),
            $this->mappings->ofSets($setIds),
        );

        return $this->prices->hasPriceOn($printingIds, $this->today());
    }

    /**
     * The date of the price guides is a Paris date.
     */
    private function today(): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone('Europe/Paris'));
    }

    private function loadProducts(PricingModule $module): void
    {
        $list = $this->source->productList($module->code(), $module->cardmarketGameId());
        $loadedAt = $this->state->productsLoadedAt($module->code());
        if (null !== $loadedAt && $list->createdAt <= $loadedAt) {
            return;
        }
        // The file is already on disk: the lazy iterable is read inside the repository's transaction.
        $this->products->replaceAll($module->code(), $list->products);
        $this->state->markProductsLoaded($module->code(), $list->createdAt);
    }

    /**
     * @param list<string>|null $wanted
     *
     * @return array<string, PricedSetView> the followed and ready sets of the game by id, restricted to $wanted when
     *                                      given
     */
    private function targetedSets(string $game, ?array $wanted): array
    {
        /** @var list<PricedSetView> $sets */
        $sets = $this->queries->ask(new ListPricedSets($game));
        $wanted = null === $wanted ? null : array_flip(array_map(strtolower(...), $wanted));
        $targeted = [];
        foreach ($sets as $set) {
            if (null === $wanted || isset($wanted[strtolower($set->setId)])) {
                $targeted[$set->setId] = $set;
            }
        }

        return $targeted;
    }

    /**
     * The versions are split into groups: one per separate edition of the module, in the declared order, then the
     * main group (edition null) with all the other versions. Each group is matched with its own link, in that order;
     * an expansion used by a group (or by a manual link of the set) is never chosen by the heuristic of another
     * group. Without separate edition there is a single group, matched exactly as a whole set.
     *
     * A separate edition without manual link is matched only when its pair is listed at Cardmarket
     * (HeuristicExpansion::pairIsPresent): with a single expansion holding the names, nothing tells whether it is the
     * edition's or the other versions'. Then that edition, and the main group too unless it has a manual link, are left
     * unlinked (a stale heuristic link is dropped) and their cards unmatched: no price is better than a wrong one.
     *
     * A set of Asian cards (added from Yugipedia: SK2 in Japanese) is never matched by the heuristic ($heuristic
     * false): its English names would find the English cards, at other prices. Only its manual links are followed;
     * a stale heuristic link is dropped.
     *
     * @return int the number of cards left without mapping, added up over the groups
     */
    private function mapSet(PricingModule $module, string $setId, bool $heuristic = true): int
    {
        /** @var list<PrintingView> $views */
        $views = $this->queries->ask(new GetSetPrintings($setId));
        $editions = array_map(strtolower(...), $module->separateEditions());
        /** @var array<string, list<PrintingToMatch>> $groups edition ('' for the main group) => versions */
        $groups = array_fill_keys($editions, []);
        $groups[self::MAIN_GROUP] = [];
        foreach ($views as $view) {
            $englishName = $view->cardNames['en'] ?? '';
            if ('' === $englishName) {
                continue;
            }
            $finish = strtolower($view->finish);
            $groups[\in_array($finish, $editions, true) ? $finish : self::MAIN_GROUP][] = new PrintingToMatch($view->printingId, $view->cardId, $englishName, $view->rarityCode, $view->raritySortOrder, $view->finish, $view->cardmarketId, $view->number);
        }

        // Manual mappings are kept: their printings and products are left out of the computation, in every group.
        $kept = array_values(array_filter(
            $this->mappings->ofSet($setId),
            static fn (PriceMapping $mapping): bool => MappingOrigin::Manual === $mapping->origin(),
        ));
        /** @var array<string, SetMarketLink> $links edition ('' for the main group) => link */
        $links = [];
        /** @var array<string, int> $manualExpansions edition ('' for the main group) => expansion of its manual link */
        $manualExpansions = [];
        foreach ($this->links->ofSet($setId) as $link) {
            $links[$link->edition() ?? self::MAIN_GROUP] = $link;
            if ($link->isManual()) {
                $manualExpansions[$link->edition() ?? self::MAIN_GROUP] = $link->expansionId();
            }
        }

        $strategy = $module->mappingStrategy();
        $game = $module->code();
        /** @var array<int, true> $chosen expansions used by the groups already matched */
        $chosen = [];
        $proposed = [];
        $unmatchedCards = 0;
        $pairMissing = false;
        foreach ($groups as $key => $printings) {
            $edition = self::MAIN_GROUP === $key ? null : (string) $key;
            $link = $links[$key] ?? null;
            if (null !== $edition && [] === $printings) {
                // An edition without any version: a stale heuristic link is dropped, a manual one is never touched.
                if (null !== $link && !$link->isManual()) {
                    $this->links->remove($setId, $edition);
                }
                continue;
            }
            if (!$heuristic && !($link?->isManual() ?? false)) {
                if (null !== $link) {
                    $this->links->remove($setId, $edition);
                }
                $unmatchedCards += \count(array_unique(array_map(static fn (PrintingToMatch $printing): string => $printing->cardId, $printings)));
                continue;
            }
            if (!($link?->isManual() ?? false)) {
                if (null !== $edition && !$this->pairIsPresent($printings, $game)) {
                    $pairMissing = true;
                }
                if ($pairMissing) {
                    if (null !== $link) {
                        $this->links->remove($setId, $edition);
                    }
                    $unmatchedCards += \count(array_unique(array_map(static fn (PrintingToMatch $printing): string => $printing->cardId, $printings)));
                    continue;
                }
            }

            // A group's own manual link is used as is by the strategy: only the other groups' expansions are taken.
            $otherManual = $manualExpansions;
            unset($otherManual[$key]);
            $taken = array_values(array_unique([...array_keys($chosen), ...array_values($otherManual)]));
            $result = $strategy->match($printings, $link, $kept, $this->products, $game, $taken);

            if (null !== $result->expansionId && !($link?->isManual() ?? false)) {
                $this->links->save(SetMarketLink::heuristic($setId, $result->expansionId, $edition));
            } elseif (null === $result->expansionId && null !== $link && !$link->isManual()) {
                // No expansion passes any more: a stale heuristic link is dropped, a manual one is never touched.
                $this->links->remove($setId, $edition);
            }
            if (null !== $result->expansionId) {
                $chosen[$result->expansionId] = true;
            }
            array_push($proposed, ...$result->mappings);
            $unmatchedCards += \count($result->unmatchedCardIds);
        }

        $now = $this->clock->now();
        $this->mappings->replaceComputed($setId, array_map(
            static fn (ProposedMapping $mapping): PriceMapping => new PriceMapping($mapping->printingId, $setId, $game, $mapping->productId, $mapping->variant, $mapping->origin, $now),
            $proposed,
        ));

        return $unmatchedCards;
    }

    /**
     * @param list<PrintingToMatch> $printings
     */
    private function pairIsPresent(array $printings, string $game): bool
    {
        $names = array_values(array_unique(array_map(static fn (PrintingToMatch $printing): string => $printing->englishName, $printings)));

        return HeuristicExpansion::pairIsPresent($this->products, $game, $names, \count($printings));
    }

    /**
     * @param list<string> $setIds
     *
     * @return array{0: string|null, 1: int} the date of the guide (null when it was not needed) and the number of
     *                                       prices written
     */
    private function recordPrices(PricingModule $module, array $setIds): array
    {
        /** @var array<int, list<array{string, PriceVariant}>> $targets product => [printing, variant] */
        $targets = [];
        foreach ([] === $setIds ? [] : $this->mappings->ofSets($setIds) as $mapping) {
            $targets[$mapping->productId()->toInt()][] = [$mapping->printingId(), $mapping->variant()];
        }
        if ([] === $targets) {
            return [null, 0];
        }

        $guide = $this->source->priceGuide($module->code(), $module->cardmarketGameId());
        $date = new \DateTimeImmutable($guide->date);
        $batch = [];
        $priced = 0;
        foreach ($guide->entries as $entry) {
            foreach ($targets[$entry->productId] ?? [] as [$printingId, $variant]) {
                $batch[] = new DailyPrice($printingId, $date, PriceVariant::Foil === $variant ? $entry->foil : $entry->normal);
                if (\count($batch) >= self::BATCH_SIZE) {
                    $this->prices->upsertMany($batch);
                    $priced += \count($batch);
                    $batch = [];
                }
            }
        }
        if ([] !== $batch) {
            $this->prices->upsertMany($batch);
            $priced += \count($batch);
        }

        return [$guide->date, $priced];
    }
}
