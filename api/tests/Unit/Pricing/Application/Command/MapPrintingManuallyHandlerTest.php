<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Application\Command;

use App\Catalog\Domain\Exception\PrintingNotFound;
use App\Pricing\Application\Command\MapPrintingManually;
use App\Pricing\Application\Command\MapPrintingManuallyHandler;
use App\Pricing\Domain\Exception\MarketProductNotFound;
use App\Pricing\Domain\MappingOrigin;
use App\Pricing\Domain\MarketProduct;
use App\Pricing\Domain\PriceMapping;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;
use App\Tests\Pricing\InMemory\InMemoryMarketProductRepository;
use App\Tests\Pricing\InMemory\InMemoryPriceMappingRepository;
use App\Tests\Pricing\StubPricingCatalog;
use App\Tests\Shared\FrozenClock;
use PHPUnit\Framework\TestCase;

final class MapPrintingManuallyHandlerTest extends TestCase
{
    private const SET = '0197c4e0-0000-7000-8000-00000000000a';
    private const PRINTING = '0197c4e0-0000-7000-8000-0000000000b1';

    private InMemoryMarketProductRepository $products;
    private InMemoryPriceMappingRepository $mappings;
    private MapPrintingManuallyHandler $handler;

    protected function setUp(): void
    {
        $catalog = (new StubPricingCatalog())->addSet(self::SET)->addPrinting(self::SET, self::PRINTING, 'c1', 'Alpha Dragon');
        $this->products = new InMemoryMarketProductRepository();
        $this->products->replaceAll('yugioh', [new MarketProduct('yugioh', ProductId::fromInt(11), 'Alpha Dragon', 100)]);
        $this->products->replaceAll('magic', [new MarketProduct('magic', ProductId::fromInt(77), 'Alpha Dragon', 700)]);
        $this->mappings = new InMemoryPriceMappingRepository();
        $this->handler = new MapPrintingManuallyHandler($catalog, $this->products, $this->mappings, new FrozenClock('2026-12-20 10:00:00'));
    }

    public function test_the_mapping_becomes_manual_and_replaces_a_computed_one(): void
    {
        $this->mappings->replaceComputed(self::SET, [PriceMapping::heuristic(self::PRINTING, self::SET, 'yugioh', ProductId::fromInt(12), PriceVariant::Normal, new \DateTimeImmutable('2026-12-01'))]);

        ($this->handler)(new MapPrintingManually(self::PRINTING, 11, 'foil'));

        self::assertEquals(
            new PriceMapping(self::PRINTING, self::SET, 'yugioh', ProductId::fromInt(11), PriceVariant::Foil, MappingOrigin::Manual, new \DateTimeImmutable('2026-12-20 10:00:00')),
            $this->mappings->ofPrinting(self::PRINTING),
        );
    }

    public function test_a_product_unknown_for_the_game_of_the_printing_is_refused(): void
    {
        $this->expectException(MarketProductNotFound::class);

        // 77 exists, but for Magic.
        ($this->handler)(new MapPrintingManually(self::PRINTING, 77, 'normal'));
    }

    public function test_a_non_positive_product_is_unknown(): void
    {
        $this->expectException(MarketProductNotFound::class);

        ($this->handler)(new MapPrintingManually(self::PRINTING, 0, 'normal'));
    }

    public function test_an_unknown_printing_is_refused(): void
    {
        $this->expectException(PrintingNotFound::class);

        ($this->handler)(new MapPrintingManually('0197c4e0-0000-7000-8000-0000000000ff', 11, 'normal'));
    }
}
