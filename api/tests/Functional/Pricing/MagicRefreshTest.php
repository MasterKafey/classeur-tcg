<?php

declare(strict_types=1);

namespace App\Tests\Functional\Pricing;

use App\Catalog\Application\Command\ForceSetSync;
use App\Catalog\Application\Command\SyncSetList;
use App\Catalog\Application\Query\GetSetPrintings;
use App\Catalog\Application\Query\PrintingView;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetRepository;
use App\Pricing\Application\Command\RefreshPrices;
use App\Pricing\Domain\MappingOrigin;
use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Pricing\Domain\Port\PriceRepository;
use App\Pricing\Domain\PriceVariant;
use App\Shared\Application\CommandBus;
use App\Shared\Application\QueryBus;
use App\Tests\Functional\Catalog\CatalogApiTestCase;

final class MagicRefreshTest extends CatalogApiTestCase
{
    public function test_a_magic_refresh_prices_the_demo_set_by_exact_id_with_foil_fields_for_foil_versions(): void
    {
        $bus = static::getContainer()->get(CommandBus::class);
        $bus->dispatch(new SyncSetList('magic'));
        $set = static::getContainer()->get(SetRepository::class)->findByCode(GameCode::fromString('magic'), 'DMG1');
        self::assertNotNull($set);
        $setId = $set->id()->toString();
        $bus->dispatch(new ForceSetSync($setId));
        $this->loginAsAdmin();
        $this->postJson('/api/collection/followed-sets', ['setId' => $setId]);
        self::assertResponseStatusCodeSame(204);

        $bus->dispatch(new RefreshPrices('magic', [$setId]));

        /** @var list<PrintingView> $printings */
        $printings = static::getContainer()->get(QueryBus::class)->ask(new GetSetPrintings($setId));
        $ids = array_map(static fn (PrintingView $view): string => $view->printingId, $printings);
        $prices = static::getContainer()->get(PriceRepository::class)->latestFor($ids);
        $mappings = static::getContainer()->get(PriceMappingRepository::class);
        $normal = 0;
        $foil = 0;
        foreach ($printings as $printing) {
            $mapping = $mappings->ofPrinting($printing->printingId);
            self::assertNotNull($mapping, $printing->cardNames['en'].' '.$printing->finish);
            self::assertSame(MappingOrigin::Exact, $mapping->origin());
            self::assertSame($printing->cardmarketId, $mapping->productId()->toInt());
            $isFoil = 'normal' !== $printing->finish;
            self::assertSame($isFoil ? PriceVariant::Foil : PriceVariant::Normal, $mapping->variant());
            self::assertArrayHasKey($printing->printingId, $prices);
            $isFoil ? ++$foil : ++$normal;
        }
        self::assertGreaterThan(0, $foil);
        self::assertGreaterThan(0, $normal);

        // Ember Squire (product 1990001): trend 0.15 EUR normal, 1.10 EUR foil in price_guide_1.json.
        foreach ($printings as $printing) {
            if (1990001 === $printing->cardmarketId) {
                self::assertSame('normal' === $printing->finish ? 15 : 110, $prices[$printing->printingId]->price->trend);
            }
        }
    }
}
