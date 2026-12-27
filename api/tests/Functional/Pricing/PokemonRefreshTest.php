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
use App\Shared\Application\CommandBus;
use App\Shared\Application\QueryBus;
use App\Tests\Functional\Catalog\CatalogApiTestCase;

final class PokemonRefreshTest extends CatalogApiTestCase
{
    private string $setId;

    /** @return list<PrintingView> */
    private function syncAndFollow(): array
    {
        $bus = static::getContainer()->get(CommandBus::class);
        $bus->dispatch(new SyncSetList('pokemon'));
        $set = static::getContainer()->get(SetRepository::class)->findByCode(GameCode::fromString('pokemon'), 'PKD');
        self::assertNotNull($set);
        $this->setId = $set->id()->toString();
        $bus->dispatch(new ForceSetSync($this->setId));
        $this->loginAsAdmin();
        $this->postJson('/api/collection/followed-sets', ['setId' => $this->setId]);
        self::assertResponseStatusCodeSame(204);

        /** @var list<PrintingView> $printings */
        $printings = static::getContainer()->get(QueryBus::class)->ask(new GetSetPrintings($this->setId));

        return $printings;
    }

    private function refresh(): void
    {
        static::getContainer()->get(CommandBus::class)->dispatch(new RefreshPrices('pokemon', [$this->setId]));
    }

    public function test_a_pokemon_refresh_prices_each_version_by_exact_product_with_the_right_fields(): void
    {
        $printings = $this->syncAndFollow();
        $this->refresh();

        $ids = array_map(static fn (PrintingView $view): string => $view->printingId, $printings);
        $prices = static::getContainer()->get(PriceRepository::class)->latestFor($ids);
        $mappings = static::getContainer()->get(PriceMappingRepository::class);
        $expected = [
            '001 normal' => 10,
            '001 reverse' => 50,
            '002 pokeball' => 300,
            '002 masterball' => 2500,
            '003 normal' => 150,
            '004 cosmos' => 200,
        ];
        $seen = [];
        foreach ($printings as $printing) {
            $mapping = $mappings->ofPrinting($printing->printingId);
            self::assertNotNull($mapping, $printing->number.' '.$printing->finish);
            self::assertSame(MappingOrigin::Exact, $mapping->origin());
            $key = $printing->number.' '.$printing->finish;
            if (isset($expected[$key])) {
                self::assertSame($expected[$key], $prices[$printing->printingId]->price->trend, $key);
                $seen[] = $key;
            }
        }
        self::assertEqualsCanonicalizing(array_keys($expected), $seen);
    }

    public function test_a_manual_mapping_is_not_overwritten_by_a_new_refresh(): void
    {
        $printings = $this->syncAndFollow();
        $this->refresh();
        $mappings = static::getContainer()->get(PriceMappingRepository::class);
        $target = null;
        foreach ($printings as $printing) {
            if ('001' === $printing->number && 'reverse' === $printing->finish) {
                $target = $printing;
            }
        }
        self::assertNotNull($target);
        $exact = $mappings->ofPrinting($target->printingId);
        self::assertNotNull($exact);

        $this->client->request('PUT', '/api/admin/pricing/printings/'.$target->printingId.'/mapping', server: ['CONTENT_TYPE' => 'application/json'], content: '{"productId":2990002,"variant":"normal"}');
        self::assertResponseStatusCodeSame(204);

        $this->refresh();

        $after = $mappings->ofPrinting($target->printingId);
        self::assertNotNull($after);
        self::assertSame(MappingOrigin::Manual, $after->origin());
        self::assertSame(2990002, $after->productId()->toInt());
    }
}
