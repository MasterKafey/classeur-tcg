<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Application\Command;

use App\Pricing\Application\Command\RefreshPrices;
use App\Pricing\Application\Command\RefreshPricesHandler;
use App\Pricing\Application\Exception\PriceSourceUnavailable;
use App\Pricing\Application\Port\GuideEntry;
use App\Pricing\Domain\DailyPrice;
use App\Pricing\Domain\MappingOrigin;
use App\Pricing\Domain\MarketProduct;
use App\Pricing\Domain\Matching\MappingStrategy;
use App\Pricing\Domain\Matching\MatchResult;
use App\Pricing\Domain\Matching\NameAndOrderMatcher;
use App\Pricing\Domain\Matching\PrintingToMatch;
use App\Pricing\Domain\Port\MarketProductRepository;
use App\Pricing\Domain\Port\PriceRepository;
use App\Pricing\Domain\Price;
use App\Pricing\Domain\PriceMapping;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;
use App\Pricing\Domain\SetMarketLink;
use App\Tests\Pricing\FakePriceSource;
use App\Tests\Pricing\FixedPricingModules;
use App\Tests\Pricing\InMemory\InMemoryMarketProductRepository;
use App\Tests\Pricing\InMemory\InMemoryPriceMappingRepository;
use App\Tests\Pricing\InMemory\InMemoryPriceRepository;
use App\Tests\Pricing\InMemory\InMemoryPricingStateRepository;
use App\Tests\Pricing\InMemory\InMemorySetMarketLinkRepository;
use App\Tests\Pricing\SpyPricingLogger;
use App\Tests\Pricing\StubPricingCatalog;
use App\Tests\Shared\FrozenClock;
use PHPUnit\Framework\TestCase;

final class RefreshPricesHandlerTest extends TestCase
{
    private const GAME = 'yugioh';
    private const SET_A = 'set-a';
    private const SET_B = 'set-b';
    private const SET_C = 'set-c';
    private const UNFOLLOWED = 'set-unfollowed';
    private const DEMO = 'demo';
    private const DEMO_SET = 'set-demo';

    private StubPricingCatalog $catalog;
    private FakePriceSource $source;
    private InMemoryMarketProductRepository $products;
    private InMemoryPricingStateRepository $state;
    private InMemorySetMarketLinkRepository $links;
    private InMemoryPriceMappingRepository $mappings;
    private PriceRepository $prices;
    private SpyPricingLogger $logger;

    protected function setUp(): void
    {
        $this->catalog = (new StubPricingCatalog())
            ->addSet(self::SET_A)
            ->addPrinting(self::SET_A, 'p-a1', 'c1', 'Alpha Dragon', 'C', 10)
            ->addPrinting(self::SET_A, 'p-a2', 'c1', 'Alpha Dragon', 'UR', 50)
            ->addPrinting(self::SET_A, 'p-a3', 'c2', 'Beta Knight', 'C', 10)
            ->addSet(self::SET_B)
            ->addPrinting(self::SET_B, 'p-b1', 'c3', 'Gamma Mage', 'SR', 30)
            ->addPrinting(self::SET_B, 'p-b2', 'c4', 'Delta Golem', 'C', 10)
            ->addSet(self::SET_C)
            // Two versions, one Cardmarket product: no mapping for this card, never a guess.
            ->addPrinting(self::SET_C, 'p-c1', 'c5', 'Epsilon Wyrm', 'C', 10)
            ->addPrinting(self::SET_C, 'p-c2', 'c5', 'Epsilon Wyrm', 'SR', 30)
            // Without English name: left out of the matching.
            ->addPrinting(self::SET_C, 'p-c3', 'c6', null)
            ->addSet(self::UNFOLLOWED, priced: false)
            ->addPrinting(self::UNFOLLOWED, 'p-u1', 'c7', 'Zeta Hound')
            ->addSet('set-magic', game: 'magic')
            ->addPrinting('set-magic', 'p-m1', 'c8', 'Alpha Dragon', game: 'magic');

        $this->source = new FakePriceSource(
            products: [
                $this->product(11, 'Alpha Dragon', 100),
                $this->product(12, 'Alpha Dragon', 100),
                $this->product(13, 'Beta Knight', 100),
                $this->product(21, 'Gamma Mage', 200),
                $this->product(22, 'Delta Golem', 200),
                $this->product(31, 'Epsilon Wyrm', 300),
                $this->product(41, 'Zeta Hound', 400),
            ],
            entries: [
                $this->entry(11, 100),
                $this->entry(12, 1200),
                $this->entry(13, 300),
                $this->entry(21, 2100),
                $this->entry(22, 2200),
                $this->entry(31, 3100),
                $this->entry(41, 4100),
                $this->entry(99, 9900),
            ],
        );
        $this->products = new InMemoryMarketProductRepository();
        $this->state = new InMemoryPricingStateRepository();
        $this->links = new InMemorySetMarketLinkRepository();
        $this->mappings = new InMemoryPriceMappingRepository();
        $this->prices = new InMemoryPriceRepository();
        $this->logger = new SpyPricingLogger();
    }

    public function test_a_newer_product_list_replaces_the_products(): void
    {
        $this->state->markProductsLoaded(self::GAME, new \DateTimeImmutable('2026-12-19 02:00:00+01:00'));

        $this->refresh(new RefreshPrices(self::GAME));

        self::assertTrue($this->products->exists(self::GAME, 11));
        self::assertEquals(new \DateTimeImmutable('2026-12-20 02:12:31+01:00'), $this->state->productsLoadedAt(self::GAME));
    }

    public function test_a_product_list_of_the_same_date_is_not_reloaded(): void
    {
        $this->state->markProductsLoaded(self::GAME, new \DateTimeImmutable('2026-12-20 02:12:31+01:00'));

        $this->refresh(new RefreshPrices(self::GAME));

        self::assertFalse($this->products->exists(self::GAME, 11));
    }

    public function test_followed_sets_are_mapped_then_each_mapped_version_is_priced_at_the_guide_date(): void
    {
        $this->refresh(new RefreshPrices(self::GAME));

        self::assertSame(['p-a1' => 11, 'p-a2' => 12, 'p-a3' => 13], $this->pairs(self::SET_A));
        self::assertSame(['p-b1' => 21, 'p-b2' => 22], $this->pairs(self::SET_B));
        self::assertSame([], $this->pairs(self::SET_C));
        foreach ($this->mappings->ofSets([self::SET_A, self::SET_B]) as $mapping) {
            self::assertSame(MappingOrigin::Heuristic, $mapping->origin());
            self::assertSame(self::GAME, $mapping->game());
        }
        self::assertEquals(SetMarketLink::heuristic(self::SET_A, 100), $this->links->get(self::SET_A));
        self::assertEquals(SetMarketLink::heuristic(self::SET_B, 200), $this->links->get(self::SET_B));

        $latest = $this->prices->latestFor(['p-a1', 'p-a2', 'p-a3', 'p-b1', 'p-b2', 'p-c1', 'p-c2', 'p-c3', 'p-u1']);
        self::assertSame(['p-a1' => 100, 'p-a2' => 1200, 'p-a3' => 300, 'p-b1' => 2100, 'p-b2' => 2200], $this->trends($latest));
        foreach ($latest as $price) {
            self::assertSame('2026-12-20', $price->date->format('Y-m-d'));
        }
        self::assertEquals($this->entry(12, 1200)->normal, $latest['p-a2']->price);
    }

    public function test_the_guide_is_read_once_for_all_the_sets(): void
    {
        $this->refresh(new RefreshPrices(self::GAME));

        self::assertSame(1, $this->source->priceGuideCalls);
        self::assertSame(1, $this->source->productListCalls);
    }

    public function test_the_refresh_is_logged(): void
    {
        $this->refresh(new RefreshPrices(self::GAME));

        self::assertSame(
            [['game' => self::GAME, 'date' => '2026-12-20', 'sets' => 3, 'priced' => 5, 'unmatchedCards' => 1]],
            $this->logger->contextsOf('pricing.refreshed'),
        );
    }

    public function test_unmatched_cards_are_added_up_over_the_sets_and_nothing_is_priced_without_mapping(): void
    {
        $this->catalog
            ->addSet('set-e')
            ->addPrinting('set-e', 'p-e1', 'c11', 'Epsilon Wyrm', 'C', 10)
            ->addPrinting('set-e', 'p-e2', 'c11', 'Epsilon Wyrm', 'SR', 30);

        $this->refresh(new RefreshPrices(self::GAME, [self::SET_C, 'set-e']));

        self::assertSame(
            [['game' => self::GAME, 'date' => null, 'sets' => 2, 'priced' => 0, 'unmatchedCards' => 2]],
            $this->logger->contextsOf('pricing.refreshed'),
        );
        self::assertSame(0, $this->source->priceGuideCalls);
    }

    public function test_given_set_ids_are_compared_case_insensitively(): void
    {
        $this->refresh(new RefreshPrices(self::GAME, [strtoupper(self::SET_A)]));

        self::assertSame(['p-a1' => 11, 'p-a2' => 12, 'p-a3' => 13], $this->pairs(self::SET_A));
        self::assertSame([], $this->pairs(self::SET_B));
    }

    public function test_a_foil_version_receives_the_foil_fields(): void
    {
        $this->mappings->saveManual(PriceMapping::manual('p-b1', self::SET_B, self::GAME, ProductId::fromInt(21), PriceVariant::Foil, new \DateTimeImmutable('2026-12-01')));

        $this->refresh(new RefreshPrices(self::GAME));

        self::assertEquals($this->entry(21, 2100)->foil, $this->prices->latestFor(['p-b1'])['p-b1']->price);
    }

    public function test_an_existing_manual_mapping_is_kept_and_its_product_given_to_no_other_version(): void
    {
        // An admin says the ultra rare is product 11 (the matcher would have said 12).
        $this->mappings->saveManual(PriceMapping::manual('p-a2', self::SET_A, self::GAME, ProductId::fromInt(11), PriceVariant::Normal, new \DateTimeImmutable('2026-12-01')));

        $this->refresh(new RefreshPrices(self::GAME));

        $manual = $this->mappings->ofPrinting('p-a2');
        self::assertNotNull($manual);
        self::assertSame(MappingOrigin::Manual, $manual->origin());
        self::assertSame(['p-a1' => 12, 'p-a2' => 11, 'p-a3' => 13], $this->pairs(self::SET_A));
        self::assertSame(100, $this->prices->latestFor(['p-a2'])['p-a2']->price->trend);
    }

    public function test_a_manual_set_link_is_never_replaced(): void
    {
        $this->links->save(SetMarketLink::manual(self::SET_B, 999));

        $this->refresh(new RefreshPrices(self::GAME));

        self::assertEquals(SetMarketLink::manual(self::SET_B, 999), $this->links->get(self::SET_B));
        self::assertSame([], $this->pairs(self::SET_B));
    }

    public function test_a_heuristic_link_is_removed_when_no_expansion_passes_the_threshold_but_a_manual_one_stays(): void
    {
        $this->links->save(SetMarketLink::heuristic(self::SET_B, 999));
        $this->links->save(SetMarketLink::heuristic(self::SET_C, 998));
        $source = new FakePriceSource(products: [$this->product(1, 'Unrelated', 1)], entries: []);
        $this->source = $source;

        $this->refresh(new RefreshPrices(self::GAME, [self::SET_B]));
        self::assertNull($this->links->get(self::SET_B));

        $this->links->save(SetMarketLink::manual(self::SET_B, 999));
        $this->products->replaceAll(self::GAME, []);
        $this->refresh(new RefreshPrices(self::GAME, [self::SET_B]));
        self::assertEquals(SetMarketLink::manual(self::SET_B, 999), $this->links->get(self::SET_B));
        self::assertEquals(SetMarketLink::heuristic(self::SET_C, 998), $this->links->get(self::SET_C));
    }

    public function test_a_japanese_set_gets_no_heuristic_link_and_its_stale_one_is_dropped(): void
    {
        // Its English names match an English expansion: the prices would be the English cards'.
        $this->catalog->addSet('set-jp', region: 'JP')->addPrinting('set-jp', 'p-j1', 'c9', 'Gamma Mage', 'SR', 30);
        $this->links->save(SetMarketLink::heuristic('set-jp', 200));

        $this->refresh(new RefreshPrices(self::GAME));

        self::assertNull($this->links->get('set-jp'));
        self::assertSame([], $this->pairs('set-jp'));
        self::assertSame(['p-b1' => 21, 'p-b2' => 22], $this->pairs(self::SET_B), 'the English sets are matched as before');
    }

    public function test_a_manual_link_of_an_asian_set_is_followed(): void
    {
        foreach (['KR', 'AE', 'JA', 'TC', 'SC'] as $i => $region) {
            $this->catalog->addSet('set-'.$region, region: $region)->addPrinting('set-'.$region, 'p-'.strtolower($region), 'c-'.strtolower($region), 'Gamma Mage', 'SR', 30);
            if (0 === $i) {
                $this->links->save(SetMarketLink::manual('set-'.$region, 200));
            }
        }

        $this->refresh(new RefreshPrices(self::GAME));

        self::assertEquals(SetMarketLink::manual('set-KR', 200), $this->links->get('set-KR'));
        self::assertSame(['p-kr' => 21], $this->pairs('set-KR'));
        foreach (['AE', 'JA', 'TC', 'SC'] as $region) {
            self::assertNull($this->links->get('set-'.$region), $region);
        }
    }

    public function test_given_set_ids_touch_only_those_sets(): void
    {
        $this->refresh(new RefreshPrices(self::GAME, [self::SET_A, self::UNFOLLOWED]));

        self::assertSame(['p-a1' => 11, 'p-a2' => 12, 'p-a3' => 13], $this->pairs(self::SET_A));
        self::assertSame([], $this->pairs(self::SET_B));
        self::assertSame([], $this->pairs(self::UNFOLLOWED));
        self::assertNull($this->links->get(self::SET_B));
        self::assertSame(['p-a1', 'p-a2', 'p-a3'], array_keys($this->prices->latestFor(['p-a1', 'p-a2', 'p-a3', 'p-b1', 'p-b2', 'p-u1'])));
    }

    public function test_the_product_list_is_not_loaded_when_no_set_is_targeted(): void
    {
        $this->refresh(new RefreshPrices(self::GAME, ['unknown-set']));

        self::assertSame(0, $this->source->productListCalls);
        self::assertSame(0, $this->source->priceGuideCalls);
        self::assertFalse($this->products->exists(self::GAME, 11));
        self::assertNull($this->state->productsLoadedAt(self::GAME));
    }

    public function test_a_game_without_pricing_module_is_ignored_with_a_log_line(): void
    {
        $this->refresh(new RefreshPrices('magic'));

        self::assertSame(0, $this->source->productListCalls);
        self::assertSame(0, $this->source->priceGuideCalls);
        self::assertSame([], $this->pairs('set-magic'));
        self::assertSame([['game' => 'magic']], $this->logger->contextsOf('pricing.game_without_module'));
    }

    public function test_an_unavailable_guide_propagates_and_leaves_the_recorded_prices_intact(): void
    {
        $this->source->guideDate = '2026-12-19';
        $this->refresh(new RefreshPrices(self::GAME));
        $before = $this->prices->latestFor(['p-a1', 'p-b1']);

        $this->source->guideDate = '2026-12-20';
        $this->source->entries = [$this->entry(11, 7777), $this->entry(21, 7777)];
        $this->source->priceGuideFails = true;
        try {
            $this->refresh(new RefreshPrices(self::GAME));
            self::fail('PriceSourceUnavailable expected');
        } catch (PriceSourceUnavailable) {
        }

        self::assertEquals($before, $this->prices->latestFor(['p-a1', 'p-b1']));
        self::assertCount(1, $this->logger->contextsOf('pricing.refreshed'));
    }

    public function test_an_unavailable_product_list_propagates_before_anything_is_written(): void
    {
        $this->source->productListFails = true;

        try {
            $this->refresh(new RefreshPrices(self::GAME));
            self::fail('PriceSourceUnavailable expected');
        } catch (PriceSourceUnavailable) {
        }

        self::assertSame([], $this->pairs(self::SET_A));
        self::assertSame(0, $this->source->priceGuideCalls);
    }

    public function test_a_second_run_the_same_day_updates_the_values_without_duplicates(): void
    {
        $this->refresh(new RefreshPrices(self::GAME));
        $this->source->entries = [$this->entry(11, 150)];

        $this->refresh(new RefreshPrices(self::GAME));

        $history = $this->prices->historyOf('p-a1', new \DateTimeImmutable('2026-01-01'));
        self::assertCount(1, $history);
        self::assertSame(150, $history[0]->price->trend);
    }

    public function test_a_catch_up_refresh_does_nothing_when_the_prices_of_today_are_recorded(): void
    {
        $this->refresh(new RefreshPrices(self::GAME));
        $this->source->entries = [$this->entry(11, 5555)];

        $this->refresh(new RefreshPrices(self::GAME, skipIfPricedToday: true));

        self::assertSame(1, $this->source->priceGuideCalls);
        self::assertSame(1, $this->source->productListCalls);
        self::assertSame(100, $this->trends($this->prices->latestFor(['p-a1']))['p-a1']);
        self::assertSame([['game' => self::GAME, 'date' => '2026-12-20']], $this->logger->contextsOf('pricing.already_priced'));
        self::assertCount(1, $this->logger->contextsOf('pricing.refreshed'));
    }

    public function test_a_catch_up_refresh_runs_when_only_older_prices_are_recorded(): void
    {
        $this->source->guideDate = '2026-12-19';
        $this->refresh(new RefreshPrices(self::GAME));
        $this->source->guideDate = '2026-12-20';
        $this->source->entries = [$this->entry(11, 5555)];

        $this->refresh(new RefreshPrices(self::GAME, skipIfPricedToday: true));

        self::assertSame(2, $this->source->priceGuideCalls);
        self::assertSame(5555, $this->trends($this->prices->latestFor(['p-a1']))['p-a1']);
        self::assertSame([], $this->logger->contextsOf('pricing.already_priced'));
    }

    public function test_the_day_of_the_catch_up_is_the_day_in_paris(): void
    {
        $this->refresh(new RefreshPrices(self::GAME));

        // 23:30 UTC on the 19th is already the 20th in Paris.
        $this->refresh(new RefreshPrices(self::GAME, skipIfPricedToday: true), now: '2026-12-19 23:30:00 UTC');

        self::assertSame(1, $this->source->priceGuideCalls);
        self::assertCount(1, $this->logger->contextsOf('pricing.already_priced'));
    }

    public function test_a_plain_refresh_runs_even_when_the_prices_of_today_are_recorded(): void
    {
        $this->refresh(new RefreshPrices(self::GAME));
        $this->refresh(new RefreshPrices(self::GAME));

        self::assertSame(2, $this->source->priceGuideCalls);
    }

    public function test_prices_are_written_by_batches_of_1000(): void
    {
        $spy = new class(new InMemoryPriceRepository()) implements PriceRepository {
            /** @var list<int> */
            public array $batches = [];

            public function __construct(private readonly PriceRepository $inner)
            {
            }

            public function upsertMany(array $prices): void
            {
                $this->batches[] = \count($prices);
                $this->inner->upsertMany($prices);
            }

            public function insertMissing(array $prices): int
            {
                return $this->inner->insertMissing($prices);
            }

            public function hasPriceOn(array $printingIds, \DateTimeImmutable $date): bool
            {
                return $this->inner->hasPriceOn($printingIds, $date);
            }

            public function latestFor(array $printingIds): array
            {
                return $this->inner->latestFor($printingIds);
            }

            public function historyOf(string $printingId, \DateTimeImmutable $since): array
            {
                return $this->inner->historyOf($printingId, $since);
            }

            public function valueHistory(array $quantities, \DateTimeImmutable $since): array
            {
                return $this->inner->valueHistory($quantities, $since);
            }
        };
        $this->prices = $spy;
        $this->catalog->addSet('set-big');
        $entries = [];
        for ($i = 1; $i <= 2001; ++$i) {
            $this->mappings->saveManual(PriceMapping::manual('big-'.$i, 'set-big', self::GAME, ProductId::fromInt(10000 + $i), PriceVariant::Normal, new \DateTimeImmutable('2026-12-01')));
            $entries[] = $this->entry(10000 + $i, $i);
        }
        $this->source->entries = $entries;

        $this->refresh(new RefreshPrices(self::GAME, ['set-big']));

        self::assertSame([1000, 1000, 1], $spy->batches);
        self::assertSame(2001, $this->logger->contextsOf('pricing.refreshed')[0]['priced']);
    }

    public function test_magic_printings_are_mapped_by_exact_id_with_origin_exact_and_priced_with_their_variant(): void
    {
        $this->magicSet();

        $this->refresh(new RefreshPrices('magic', ['set-mtg']), FixedPricingModules::magic());

        $normal = $this->mappings->ofPrinting('m-n');
        $foil = $this->mappings->ofPrinting('m-f');
        self::assertNotNull($normal);
        self::assertNotNull($foil);
        self::assertSame([MappingOrigin::Exact, 71, PriceVariant::Normal, 'magic'], [$normal->origin(), $normal->productId()->toInt(), $normal->variant(), $normal->game()]);
        self::assertSame([MappingOrigin::Exact, 71, PriceVariant::Foil], [$foil->origin(), $foil->productId()->toInt(), $foil->variant()]);
        // No Cardmarket expansion is needed nor recorded.
        self::assertNull($this->links->get('set-mtg'));
        self::assertSame(1, $this->logger->contextsOf('pricing.refreshed')[0]['sets'] ?? null);
        $latest = $this->prices->latestFor(['m-n', 'm-f']);
        self::assertEquals($this->entry(71, 700)->normal, $latest['m-n']->price);
        self::assertEquals($this->entry(71, 700)->foil, $latest['m-f']->price);
    }

    public function test_a_manual_mapping_survives_a_second_exact_refresh(): void
    {
        $this->magicSet();
        $this->refresh(new RefreshPrices('magic', ['set-mtg']), FixedPricingModules::magic());
        $this->mappings->saveManual(PriceMapping::manual('m-f', 'set-mtg', 'magic', ProductId::fromInt(72), PriceVariant::Normal, new \DateTimeImmutable('2026-12-01')));

        $this->refresh(new RefreshPrices('magic', ['set-mtg']), FixedPricingModules::magic());

        $manual = $this->mappings->ofPrinting('m-f');
        self::assertNotNull($manual);
        self::assertSame([MappingOrigin::Manual, 72], [$manual->origin(), $manual->productId()->toInt()]);
        self::assertSame(MappingOrigin::Exact, $this->mappings->ofPrinting('m-n')?->origin());
    }

    public function test_an_exact_mapping_is_recomputed_when_the_source_id_changes_or_the_product_disappears(): void
    {
        $this->magicSet();
        $this->refresh(new RefreshPrices('magic', ['set-mtg']), FixedPricingModules::magic());

        // The source now says product 72 for the normal printing and 999 (not a product) for the foil one.
        $this->catalog->changeCardmarketId('m-n', 72);
        $this->catalog->changeCardmarketId('m-f', 999);
        $this->source->productsCreatedAt = new \DateTimeImmutable('2026-12-21 02:00:00+01:00');
        $this->refresh(new RefreshPrices('magic', ['set-mtg']), FixedPricingModules::magic());

        self::assertSame(72, $this->mappings->ofPrinting('m-n')?->productId()->toInt());
        self::assertNull($this->mappings->ofPrinting('m-f'));
    }

    public function test_each_separate_edition_is_mapped_to_its_own_expansion(): void
    {
        $this->demoSet();

        $this->refresh(new RefreshPrices(self::DEMO, [self::DEMO_SET]), $this->demoModules(['beta']));

        self::assertSame(['d-b1' => 101, 'd-b2' => 102, 'd-n1' => 201, 'd-n2' => 202], $this->pairs(self::DEMO_SET));
        self::assertEquals(SetMarketLink::heuristic(self::DEMO_SET, 100, 'beta'), $this->links->get(self::DEMO_SET, 'beta'));
        self::assertEquals(SetMarketLink::heuristic(self::DEMO_SET, 200), $this->links->get(self::DEMO_SET));
        self::assertSame(0, $this->logger->contextsOf('pricing.refreshed')[0]['unmatchedCards'] ?? null);
    }

    public function test_a_manual_edition_link_is_kept_and_its_expansion_not_given_to_the_other_group(): void
    {
        $this->demoSet();
        $this->links->save(SetMarketLink::manual(self::DEMO_SET, 200, 'beta'));

        $this->refresh(new RefreshPrices(self::DEMO, [self::DEMO_SET]), $this->demoModules(['beta']));

        self::assertSame(['d-b1' => 201, 'd-b2' => 202, 'd-n1' => 101, 'd-n2' => 102], $this->pairs(self::DEMO_SET));
        self::assertEquals(SetMarketLink::manual(self::DEMO_SET, 200, 'beta'), $this->links->get(self::DEMO_SET, 'beta'));
        self::assertEquals(SetMarketLink::heuristic(self::DEMO_SET, 100), $this->links->get(self::DEMO_SET));
    }

    public function test_a_manual_main_link_stops_the_edition_heuristic_from_choosing_the_same_expansion(): void
    {
        $this->demoSet();
        $this->links->save(SetMarketLink::manual(self::DEMO_SET, 100));

        $this->refresh(new RefreshPrices(self::DEMO, [self::DEMO_SET]), $this->demoModules(['beta']));

        self::assertSame(['d-b1' => 201, 'd-b2' => 202, 'd-n1' => 101, 'd-n2' => 102], $this->pairs(self::DEMO_SET));
        self::assertEquals(SetMarketLink::heuristic(self::DEMO_SET, 200, 'beta'), $this->links->get(self::DEMO_SET, 'beta'));
        self::assertEquals(SetMarketLink::manual(self::DEMO_SET, 100), $this->links->get(self::DEMO_SET));
    }

    public function test_without_separate_edition_the_strategy_is_called_once_as_before(): void
    {
        $this->demoSet();
        $this->links->save(SetMarketLink::manual(self::DEMO_SET, 100));
        $manual = PriceMapping::manual('d-n1', self::DEMO_SET, self::DEMO, ProductId::fromInt(101), PriceVariant::Normal, new \DateTimeImmutable('2026-12-01'));
        $this->mappings->saveManual($manual);
        $spy = new class implements MappingStrategy {
            /** @var list<array{list<string>, ?SetMarketLink, list<PriceMapping>, list<int>}> */
            public array $calls = [];

            public function match(array $printings, ?SetMarketLink $link, array $manual, MarketProductRepository $products, string $game, array $takenExpansions = []): MatchResult
            {
                $this->calls[] = [array_map(static fn (PrintingToMatch $printing): string => $printing->printingId, $printings), $link, $manual, $takenExpansions];

                return MatchResult::noExpansion();
            }
        };

        $this->refresh(new RefreshPrices(self::DEMO, [self::DEMO_SET]), $this->demoModules([], $spy));

        self::assertEquals([[['d-n1', 'd-b1', 'd-n2', 'd-b2'], SetMarketLink::manual(self::DEMO_SET, 100), [$manual], []]], $spy->calls);
    }

    public function test_a_stale_heuristic_edition_link_is_removed_when_the_edition_has_no_version(): void
    {
        $this->demoSet(withBeta: false);
        $this->catalog->addSet('set-demo-2', game: self::DEMO)->addPrinting('set-demo-2', 'e-n1', 'k9', 'Alpha', game: self::DEMO);
        $this->links->save(SetMarketLink::heuristic(self::DEMO_SET, 100, 'beta'));
        $this->links->save(SetMarketLink::manual('set-demo-2', 100, 'beta'));

        $this->refresh(new RefreshPrices(self::DEMO, [self::DEMO_SET, 'set-demo-2']), $this->demoModules(['beta']));

        self::assertNull($this->links->get(self::DEMO_SET, 'beta'));
        self::assertEquals(SetMarketLink::manual('set-demo-2', 100, 'beta'), $this->links->get('set-demo-2', 'beta'));
        self::assertSame(['d-n1' => 101, 'd-n2' => 102], $this->pairs(self::DEMO_SET));
    }

    public function test_a_one_sided_pair_links_neither_the_edition_nor_the_main_group(): void
    {
        // Only one expansion of the pair exists at Cardmarket: it cannot tell the Beta from the normal versions.
        $this->demoSet();
        $this->source->products = [
            new MarketProduct(self::DEMO, ProductId::fromInt(201), 'Alpha', 200),
            new MarketProduct(self::DEMO, ProductId::fromInt(202), 'Omega', 200),
        ];
        $this->links->save(SetMarketLink::heuristic(self::DEMO_SET, 200, 'beta'));
        $this->links->save(SetMarketLink::heuristic(self::DEMO_SET, 200));

        $this->refresh(new RefreshPrices(self::DEMO, [self::DEMO_SET]), $this->demoModules(['beta']));

        self::assertSame([], $this->pairs(self::DEMO_SET));
        self::assertNull($this->links->get(self::DEMO_SET, 'beta'));
        self::assertNull($this->links->get(self::DEMO_SET));
        // Counted per group, as the other unmatched cards: k1 and k2 in the Beta group, then in the main group.
        self::assertSame(4, $this->logger->contextsOf('pricing.refreshed')[0]['unmatchedCards'] ?? null);
    }

    public function test_a_one_sided_pair_still_follows_a_manual_edition_link(): void
    {
        $this->demoSet();
        $this->source->products = [
            new MarketProduct(self::DEMO, ProductId::fromInt(201), 'Alpha', 200),
            new MarketProduct(self::DEMO, ProductId::fromInt(202), 'Omega', 200),
        ];
        $this->links->save(SetMarketLink::manual(self::DEMO_SET, 200, 'beta'));

        $this->refresh(new RefreshPrices(self::DEMO, [self::DEMO_SET]), $this->demoModules(['beta']));

        self::assertSame(['d-b1' => 201, 'd-b2' => 202], $this->pairs(self::DEMO_SET));
        self::assertNull($this->links->get(self::DEMO_SET));
    }

    public function test_a_one_sided_set_without_separate_edition_is_linked_as_before(): void
    {
        $this->demoSet(withBeta: false);
        $this->source->products = [
            new MarketProduct(self::DEMO, ProductId::fromInt(201), 'Alpha', 200),
            new MarketProduct(self::DEMO, ProductId::fromInt(202), 'Omega', 200),
        ];

        $this->refresh(new RefreshPrices(self::DEMO, [self::DEMO_SET]), $this->demoModules(['beta']));

        self::assertSame(['d-n1' => 201, 'd-n2' => 202], $this->pairs(self::DEMO_SET));
        self::assertEquals(SetMarketLink::heuristic(self::DEMO_SET, 200), $this->links->get(self::DEMO_SET));
    }

    /**
     * Two cards in two expansions with the same names and as many products: 100 and 200.
     */
    private function demoSet(bool $withBeta = true): void
    {
        $this->catalog->addSet(self::DEMO_SET, game: self::DEMO)
            ->addPrinting(self::DEMO_SET, 'd-n1', 'k1', 'Alpha', game: self::DEMO);
        if ($withBeta) {
            $this->catalog->addPrinting(self::DEMO_SET, 'd-b1', 'k1', 'Alpha', finish: 'beta', game: self::DEMO);
        }
        $this->catalog->addPrinting(self::DEMO_SET, 'd-n2', 'k2', 'Omega', game: self::DEMO, number: '002');
        if ($withBeta) {
            $this->catalog->addPrinting(self::DEMO_SET, 'd-b2', 'k2', 'Omega', finish: 'beta', game: self::DEMO, number: '002');
        }
        $this->source->products = [
            new MarketProduct(self::DEMO, ProductId::fromInt(101), 'Alpha', 100),
            new MarketProduct(self::DEMO, ProductId::fromInt(102), 'Omega', 100),
            new MarketProduct(self::DEMO, ProductId::fromInt(201), 'Alpha', 200),
            new MarketProduct(self::DEMO, ProductId::fromInt(202), 'Omega', 200),
        ];
        $this->source->entries = [];
    }

    /**
     * @param list<string> $editions
     */
    private function demoModules(array $editions, MappingStrategy $strategy = new NameAndOrderMatcher()): FixedPricingModules
    {
        return FixedPricingModules::demo($editions, $strategy);
    }

    private function magicSet(): void
    {
        $this->catalog
            ->addSet('set-mtg', game: 'magic')
            ->addPrinting('set-mtg', 'm-n', 'mc1', 'Ember Squire', finish: 'normal', game: 'magic', cardmarketId: 71)
            ->addPrinting('set-mtg', 'm-f', 'mc1', 'Ember Squire', finish: 'foil', game: 'magic', cardmarketId: 71);
        $this->source->products = [new MarketProduct('magic', ProductId::fromInt(71), 'Ember Squire', 9911), new MarketProduct('magic', ProductId::fromInt(72), 'Other', 9911)];
        $this->source->entries = [$this->entry(71, 700), $this->entry(72, 800)];
    }

    private function refresh(RefreshPrices $command, ?FixedPricingModules $modules = null, string $now = '2026-12-20 06:00:00'): void
    {
        $handler = new RefreshPricesHandler(
            $modules ?? FixedPricingModules::yugioh(),
            $this->source,
            $this->catalog,
            $this->products,
            $this->state,
            $this->links,
            $this->mappings,
            $this->prices,
            $this->logger,
            new FrozenClock($now),
        );
        $handler($command);
    }

    /**
     * @return array<string, int> printing => product, by printing
     */
    private function pairs(string $setId): array
    {
        $pairs = [];
        foreach ($this->mappings->ofSet($setId) as $mapping) {
            $pairs[$mapping->printingId()] = $mapping->productId()->toInt();
        }
        ksort($pairs);

        return $pairs;
    }

    /**
     * @param array<string, DailyPrice> $prices
     *
     * @return array<string, int|null>
     */
    private function trends(array $prices): array
    {
        $trends = array_map(static fn (DailyPrice $price): ?int => $price->price->trend, $prices);
        ksort($trends);

        return $trends;
    }

    private function product(int $id, string $name, int $expansionId): MarketProduct
    {
        return new MarketProduct(self::GAME, ProductId::fromInt($id), $name, $expansionId);
    }

    private function entry(int $productId, int $trend): GuideEntry
    {
        return new GuideEntry(
            $productId,
            new Price($trend + 1, $trend - 1 < 0 ? 0 : $trend - 1, $trend, $trend + 2, $trend + 3, $trend + 4),
            new Price($trend + 501, $trend + 499, $trend + 500, $trend + 502, $trend + 503, $trend + 504),
        );
    }
}
