<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Application\Command;

use App\Catalog\Domain\Exception\SetNotFound;
use App\Pricing\Application\Command\RefreshPrices;
use App\Pricing\Application\Command\UnknownEdition;
use App\Pricing\Application\Command\UnlinkSetExpansion;
use App\Pricing\Application\Command\UnlinkSetExpansionHandler;
use App\Pricing\Domain\SetMarketLink;
use App\Tests\Pricing\FixedPricingModules;
use App\Tests\Pricing\InMemory\InMemorySetMarketLinkRepository;
use App\Tests\Pricing\StubPricingCatalog;
use App\Tests\Shared\SpyAsyncCommandBus;
use PHPUnit\Framework\TestCase;

final class UnlinkSetExpansionHandlerTest extends TestCase
{
    private const SET = '0197c4e0-0000-7000-8000-00000000000a';

    public function test_a_manual_link_is_removed_and_a_refresh_is_queued(): void
    {
        $links = new InMemorySetMarketLinkRepository();
        $links->save(SetMarketLink::manual(self::SET, 100));
        $bus = new SpyAsyncCommandBus();

        (new UnlinkSetExpansionHandler((new StubPricingCatalog())->addSet(self::SET), $links, $bus, FixedPricingModules::yugioh()))(new UnlinkSetExpansion(self::SET));

        self::assertNull($links->get(self::SET));
        self::assertEquals([new RefreshPrices('yugioh', [self::SET])], $bus->dispatched);
    }

    public function test_a_heuristic_link_stays_but_a_refresh_is_still_queued(): void
    {
        $links = new InMemorySetMarketLinkRepository();
        $links->save(SetMarketLink::heuristic(self::SET, 100));
        $bus = new SpyAsyncCommandBus();

        (new UnlinkSetExpansionHandler((new StubPricingCatalog())->addSet(self::SET), $links, $bus, FixedPricingModules::yugioh()))(new UnlinkSetExpansion(self::SET));

        self::assertEquals(SetMarketLink::heuristic(self::SET, 100), $links->get(self::SET));
        self::assertEquals([new RefreshPrices('yugioh', [self::SET])], $bus->dispatched);
    }

    public function test_an_unknown_set_is_refused_and_nothing_is_queued(): void
    {
        $bus = new SpyAsyncCommandBus();

        try {
            (new UnlinkSetExpansionHandler(new StubPricingCatalog(), new InMemorySetMarketLinkRepository(), $bus, FixedPricingModules::yugioh()))(new UnlinkSetExpansion(self::SET));
            self::fail('SetNotFound expected.');
        } catch (SetNotFound) {
            self::assertSame([], $bus->dispatched);
        }
    }

    public function test_unlinking_a_declared_edition_removes_only_its_manual_link(): void
    {
        $links = new InMemorySetMarketLinkRepository();
        $links->save(SetMarketLink::manual(self::SET, 100));
        $links->save(SetMarketLink::manual(self::SET, 200, 'beta'));
        $bus = new SpyAsyncCommandBus();

        (new UnlinkSetExpansionHandler((new StubPricingCatalog())->addSet(self::SET, game: 'demo'), $links, $bus, FixedPricingModules::demo(['beta'])))(new UnlinkSetExpansion(self::SET, 'beta'));

        self::assertNull($links->get(self::SET, 'beta'));
        self::assertEquals(SetMarketLink::manual(self::SET, 100), $links->get(self::SET));
        self::assertEquals([new RefreshPrices('demo', [self::SET])], $bus->dispatched);
    }

    public function test_unlinking_an_edition_the_module_does_not_declare_is_refused_and_nothing_is_queued(): void
    {
        $links = new InMemorySetMarketLinkRepository();
        $links->save(SetMarketLink::manual(self::SET, 100));
        $bus = new SpyAsyncCommandBus();

        try {
            (new UnlinkSetExpansionHandler((new StubPricingCatalog())->addSet(self::SET), $links, $bus, FixedPricingModules::yugioh()))(new UnlinkSetExpansion(self::SET, 'beta'));
            self::fail('UnknownEdition expected.');
        } catch (UnknownEdition) {
            self::assertEquals(SetMarketLink::manual(self::SET, 100), $links->get(self::SET));
            self::assertSame([], $bus->dispatched);
        }
    }
}
