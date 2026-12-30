<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Application\Command;

use App\Catalog\Domain\Exception\SetNotFound;
use App\Pricing\Application\Command\LinkSetToExpansion;
use App\Pricing\Application\Command\LinkSetToExpansionHandler;
use App\Pricing\Application\Command\RefreshPrices;
use App\Pricing\Application\Command\UnknownEdition;
use App\Pricing\Application\Command\UnmapPrinting;
use App\Pricing\Application\Command\UnmapPrintingHandler;
use App\Pricing\Domain\PriceMapping;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;
use App\Pricing\Domain\SetMarketLink;
use App\Tests\Pricing\FixedPricingModules;
use App\Tests\Pricing\InMemory\InMemoryPriceMappingRepository;
use App\Tests\Pricing\InMemory\InMemorySetMarketLinkRepository;
use App\Tests\Pricing\StubPricingCatalog;
use App\Tests\Shared\SpyAsyncCommandBus;
use PHPUnit\Framework\TestCase;

final class ManualLinksHandlersTest extends TestCase
{
    private const SET = '0197c4e0-0000-7000-8000-00000000000a';

    public function test_unmapping_removes_only_a_manual_mapping(): void
    {
        $mappings = new InMemoryPriceMappingRepository();
        $mappings->saveManual(PriceMapping::manual('p-1', self::SET, 'yugioh', ProductId::fromInt(11), PriceVariant::Normal, new \DateTimeImmutable('2026-12-01')));
        $mappings->replaceComputed(self::SET, [PriceMapping::heuristic('p-2', self::SET, 'yugioh', ProductId::fromInt(12), PriceVariant::Normal, new \DateTimeImmutable('2026-12-01'))]);
        $handler = new UnmapPrintingHandler($mappings);

        $handler(new UnmapPrinting('p-1'));
        $handler(new UnmapPrinting('p-2'));
        $handler(new UnmapPrinting('p-unknown'));

        self::assertNull($mappings->ofPrinting('p-1'));
        self::assertNotNull($mappings->ofPrinting('p-2'));
    }

    public function test_linking_a_set_records_a_manual_link(): void
    {
        $links = new InMemorySetMarketLinkRepository();
        $links->save(SetMarketLink::heuristic(self::SET, 100));

        $bus = new SpyAsyncCommandBus();

        (new LinkSetToExpansionHandler((new StubPricingCatalog())->addSet(self::SET), $links, $bus, FixedPricingModules::yugioh()))(new LinkSetToExpansion(self::SET, 200));

        self::assertEquals(SetMarketLink::manual(self::SET, 200), $links->get(self::SET));
        self::assertEquals([new RefreshPrices('yugioh', [self::SET])], $bus->dispatched);
    }

    public function test_linking_an_unknown_set_is_refused(): void
    {
        $this->expectException(SetNotFound::class);

        (new LinkSetToExpansionHandler(new StubPricingCatalog(), new InMemorySetMarketLinkRepository(), new SpyAsyncCommandBus(), FixedPricingModules::yugioh()))(new LinkSetToExpansion(self::SET, 200));
    }

    public function test_linking_a_declared_edition_records_its_own_manual_link_without_touching_the_main_one(): void
    {
        $links = new InMemorySetMarketLinkRepository();
        $links->save(SetMarketLink::heuristic(self::SET, 100));
        $bus = new SpyAsyncCommandBus();

        (new LinkSetToExpansionHandler((new StubPricingCatalog())->addSet(self::SET, game: 'demo'), $links, $bus, FixedPricingModules::demo(['beta'])))(new LinkSetToExpansion(self::SET, 200, 'beta'));

        self::assertEquals(SetMarketLink::manual(self::SET, 200, 'beta'), $links->get(self::SET, 'beta'));
        self::assertEquals(SetMarketLink::heuristic(self::SET, 100), $links->get(self::SET));
        self::assertEquals([new RefreshPrices('demo', [self::SET])], $bus->dispatched);
    }

    public function test_linking_an_edition_the_module_does_not_declare_is_refused(): void
    {
        $links = new InMemorySetMarketLinkRepository();
        $bus = new SpyAsyncCommandBus();

        try {
            (new LinkSetToExpansionHandler((new StubPricingCatalog())->addSet(self::SET), $links, $bus, FixedPricingModules::yugioh()))(new LinkSetToExpansion(self::SET, 200, 'beta'));
            self::fail('UnknownEdition expected.');
        } catch (UnknownEdition) {
            self::assertNull($links->get(self::SET, 'beta'));
            self::assertSame([], $bus->dispatched);
        }
    }
}
