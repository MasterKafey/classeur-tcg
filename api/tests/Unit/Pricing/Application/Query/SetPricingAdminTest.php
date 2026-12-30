<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Application\Query;

use App\Catalog\Domain\Exception\SetNotFound;
use App\Pricing\Application\Query\EditionLinkView;
use App\Pricing\Application\Query\ExpansionCandidate;
use App\Pricing\Application\Query\GetSetPricingAdmin;
use App\Pricing\Application\Query\GetSetPricingAdminHandler;
use App\Pricing\Application\Query\ListExpansionProducts;
use App\Pricing\Application\Query\ListExpansionProductsHandler;
use App\Pricing\Application\Query\PrintingMappingView;
use App\Pricing\Domain\MarketProduct;
use App\Pricing\Domain\PriceMapping;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;
use App\Pricing\Domain\SetMarketLink;
use App\Tests\Pricing\FixedPricingModules;
use App\Tests\Pricing\InMemory\InMemoryMarketProductRepository;
use App\Tests\Pricing\InMemory\InMemoryPriceMappingRepository;
use App\Tests\Pricing\InMemory\InMemorySetMarketLinkRepository;
use App\Tests\Pricing\StubPricingCatalog;
use PHPUnit\Framework\TestCase;

final class SetPricingAdminTest extends TestCase
{
    private const SET = '0197c4e0-0000-7000-8000-00000000000a';
    private const P1 = '0197c4e0-0000-7000-8000-000000000001';
    private const P2 = '0197c4e0-0000-7000-8000-000000000002';
    private const P3 = '0197c4e0-0000-7000-8000-000000000003';

    private InMemorySetMarketLinkRepository $links;
    private InMemoryPriceMappingRepository $mappings;
    private InMemoryMarketProductRepository $products;
    private StubPricingCatalog $catalog;

    protected function setUp(): void
    {
        $this->links = new InMemorySetMarketLinkRepository();
        $this->mappings = new InMemoryPriceMappingRepository();
        $this->products = new InMemoryMarketProductRepository();
        $this->catalog = (new StubPricingCatalog())->addSet(self::SET);
    }

    public function test_the_read_lists_the_manual_link_the_candidates_and_the_mappings_with_product_names(): void
    {
        $this->catalog
            ->addPrinting(self::SET, self::P2, 'c-2', 'Beta', 'R', 20, number: '002')
            ->addPrinting(self::SET, self::P3, 'c-1', 'Alpha', 'SR', 30, number: '001')
            ->addPrinting(self::SET, self::P1, 'c-1', 'Alpha', 'C', 10, number: '001');
        $this->products->replaceAll('yugioh', [
            new MarketProduct('yugioh', ProductId::fromInt(1), 'Alpha', 10),
            new MarketProduct('yugioh', ProductId::fromInt(2), 'Beta', 10),
            new MarketProduct('yugioh', ProductId::fromInt(3), 'Alpha', 20),
            new MarketProduct('yugioh', ProductId::fromInt(4), 'Gamma', 20),
            new MarketProduct('yugioh', ProductId::fromInt(5), 'Gamma', 30),
        ]);
        $this->links->save(SetMarketLink::manual(self::SET, 20));
        $this->mappings->saveManual(PriceMapping::manual(self::P1, self::SET, 'yugioh', ProductId::fromInt(3), PriceVariant::Foil, new \DateTimeImmutable('2026-12-01')));
        $this->mappings->saveManual(PriceMapping::manual(self::P2, self::SET, 'yugioh', ProductId::fromInt(777), PriceVariant::Normal, new \DateTimeImmutable('2026-12-01')));

        $admin = $this->handler()(new GetSetPricingAdmin(self::SET));

        self::assertSame(20, $admin->expansionId);
        self::assertSame('manual', $admin->origin);
        self::assertEquals([
            new ExpansionCandidate(10, 2, 2, ['Alpha', 'Beta']),
            new ExpansionCandidate(20, 1, 2, ['Alpha', 'Gamma']),
        ], $admin->candidates);
        self::assertEquals([
            new PrintingMappingView(self::P1, '001', 'Alpha', 'C', 'normal', 3, 'Alpha', 'foil', 'manual'),
            new PrintingMappingView(self::P3, '001', 'Alpha', 'SR', 'normal', null, null, null, null),
            new PrintingMappingView(self::P2, '002', 'Beta', 'R', 'normal', 777, null, 'normal', 'manual'),
        ], $admin->printings);
    }

    public function test_an_expansion_without_product_loaded_gives_no_link_no_candidate_and_unmapped_printings(): void
    {
        $this->catalog->addPrinting(self::SET, self::P1, 'c-1', 'Alpha', number: '001');

        $admin = $this->handler()(new GetSetPricingAdmin(self::SET));

        self::assertNull($admin->expansionId);
        self::assertNull($admin->origin);
        self::assertSame([], $admin->candidates);
        self::assertEquals([new PrintingMappingView(self::P1, '001', 'Alpha', 'C', 'normal', null, null, null, null)], $admin->printings);
    }

    public function test_a_printing_without_english_name_has_a_null_name_and_gives_no_candidate_name(): void
    {
        $this->catalog
            ->addPrinting(self::SET, self::P1, 'c-1', null, number: '001')
            ->addPrinting(self::SET, self::P2, 'c-2', 'Beta', number: '002');

        $admin = $this->handler()(new GetSetPricingAdmin(self::SET));

        self::assertSame([null, 'Beta'], array_map(static fn (PrintingMappingView $printing): ?string => $printing->englishName, $admin->printings));
    }

    public function test_an_unknown_set_is_refused(): void
    {
        $this->expectException(SetNotFound::class);

        $this->handler()(new GetSetPricingAdmin('0197c4e0-0000-7000-8000-0000000000ff'));
    }

    public function test_the_products_of_an_expansion_are_listed_by_id(): void
    {
        $this->products->replaceAll('yugioh', [
            new MarketProduct('yugioh', ProductId::fromInt(9), 'Alpha', 10),
            new MarketProduct('yugioh', ProductId::fromInt(3), 'Beta', 10),
        ]);
        $handler = new ListExpansionProductsHandler($this->products);

        self::assertSame([['productId' => 3, 'name' => 'Beta'], ['productId' => 9, 'name' => 'Alpha']], $handler(new ListExpansionProducts('yugioh', 10)));
        self::assertSame([], $handler(new ListExpansionProducts('yugioh', 99)));
    }

    public function test_a_game_without_separate_edition_has_no_edition_entry(): void
    {
        $this->catalog->addPrinting(self::SET, self::P1, 'c-1', 'Alpha', number: '001');

        self::assertSame([], $this->handler()(new GetSetPricingAdmin(self::SET))->editions);
    }

    public function test_each_declared_edition_with_versions_has_its_link_and_candidates_from_its_own_names(): void
    {
        $catalog = (new StubPricingCatalog())->addSet(self::SET, game: 'demo')
            ->addPrinting(self::SET, self::P1, 'c-1', 'Alpha', finish: 'normal', game: 'demo', number: '001')
            ->addPrinting(self::SET, self::P2, 'c-2', 'Omega', finish: 'normal', game: 'demo', number: '002')
            ->addPrinting(self::SET, self::P3, 'c-3', 'Zeta', finish: 'beta', game: 'demo', number: '003');
        $this->products->replaceAll('demo', [
            new MarketProduct('demo', ProductId::fromInt(1), 'Alpha', 10),
            new MarketProduct('demo', ProductId::fromInt(2), 'Omega', 10),
            new MarketProduct('demo', ProductId::fromInt(3), 'Zeta', 20),
        ]);
        $this->links->save(SetMarketLink::manual(self::SET, 20, 'beta'));

        $admin = (new GetSetPricingAdminHandler($catalog, $this->links, $this->mappings, $this->products, FixedPricingModules::demo(['beta', 'gamma'])))(new GetSetPricingAdmin(self::SET));

        // The main group is what the matcher hands it: the versions outside the declared editions.
        self::assertNull($admin->expansionId);
        self::assertEquals([new ExpansionCandidate(10, 2, 2, ['Alpha', 'Omega'])], $admin->candidates);
        // "gamma" has no version in the set: no entry.
        self::assertEquals([new EditionLinkView('beta', 20, 'manual', [new ExpansionCandidate(20, 1, 1, ['Zeta'])])], $admin->editions);
        self::assertCount(3, $admin->printings);
    }

    private function handler(): GetSetPricingAdminHandler
    {
        return new GetSetPricingAdminHandler($this->catalog, $this->links, $this->mappings, $this->products, FixedPricingModules::yugioh());
    }
}
