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
 * 2. Each targeted set is mapped: its heuristic link and mappings are replaced, manual ones never touched
 *    (a strategy may propose exact mappings, stored as such, without any expansion link; they are recomputed too).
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

        $setIds = $this->targetedSets($module->code(), $command->setIds);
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
            $unmatchedCards += $this->mapSet($module, $setId);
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
     * @return list<string> the followed and ready sets of the game, restricted to $wanted when given
     */
    private function targetedSets(string $game, ?array $wanted): array
    {
        /** @var list<PricedSetView> $sets */
        $sets = $this->queries->ask(new ListPricedSets($game));
        $setIds = array_map(static fn (PricedSetView $set): string => $set->setId, $sets);
        if (null === $wanted) {
            return $setIds;
        }
        $wanted = array_flip(array_map(strtolower(...), $wanted));

        return array_values(array_filter($setIds, static fn (string $setId): bool => isset($wanted[strtolower($setId)])));
    }

    /**
     * @return int the number of cards left without mapping
     */
    private function mapSet(PricingModule $module, string $setId): int
    {
        /** @var list<PrintingView> $views */
        $views = $this->queries->ask(new GetSetPrintings($setId));
        $printings = [];
        foreach ($views as $view) {
            $englishName = $view->cardNames['en'] ?? '';
            if ('' === $englishName) {
                continue;
            }
            $printings[] = new PrintingToMatch($view->printingId, $view->cardId, $englishName, $view->rarityCode, $view->raritySortOrder, $view->finish, $view->cardmarketId);
        }

        $link = $this->links->get($setId);
        // Manual mappings are kept: their printings and products are left out of the computation.
        $kept = array_values(array_filter(
            $this->mappings->ofSet($setId),
            static fn (PriceMapping $mapping): bool => MappingOrigin::Manual === $mapping->origin(),
        ));

        $result = $module->mappingStrategy()->match($printings, $link, $kept, $this->products, $module->code());

        if (null !== $result->expansionId && !($link?->isManual() ?? false)) {
            $this->links->save(SetMarketLink::heuristic($setId, $result->expansionId));
        } elseif (null === $result->expansionId && null !== $link && !$link->isManual()) {
            // No expansion passes any more: a stale heuristic link is dropped, a manual one is never touched.
            $this->links->remove($setId);
        }
        $game = $module->code();
        $now = $this->clock->now();
        $this->mappings->replaceComputed($setId, array_map(
            static fn (ProposedMapping $proposed): PriceMapping => new PriceMapping($proposed->printingId, $setId, $game, $proposed->productId, $proposed->variant, $proposed->origin, $now),
            $result->mappings,
        ));

        return \count($result->unmatchedCardIds);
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
