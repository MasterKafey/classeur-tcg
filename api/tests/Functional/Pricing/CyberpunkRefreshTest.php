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
use App\Pricing\Domain\Port\SetMarketLinkRepository;
use App\Shared\Application\CommandBus;
use App\Shared\Application\QueryBus;
use App\Tests\Functional\Catalog\CatalogApiTestCase;

/**
 * The demo Cyberpunk sets against the synthetic Cardmarket files of game 23 (api/fixtures/cardmarket): the Beta
 * versions of CPD are in an expansion of their own (9230), the other ones in 9231, the promo CPP in 9232.
 */
final class CyberpunkRefreshTest extends CatalogApiTestCase
{
    /** @var array<string, string> set code => set identifier */
    private array $sets = [];

    private function syncFollowAndRefresh(): void
    {
        $bus = static::getContainer()->get(CommandBus::class);
        $bus->dispatch(new SyncSetList('cyberpunk'));
        $this->loginAsAdmin();
        foreach (['CPD', 'CPP'] as $code) {
            $set = static::getContainer()->get(SetRepository::class)->findByCode(GameCode::fromString('cyberpunk'), $code);
            self::assertNotNull($set, $code);
            $this->sets[$code] = $set->id()->toString();
            $bus->dispatch(new ForceSetSync($this->sets[$code]));
            $this->postJson('/api/collection/followed-sets', ['setId' => $this->sets[$code]]);
            self::assertResponseStatusCodeSame(204);
        }

        $bus->dispatch(new RefreshPrices('cyberpunk'));
    }

    /** @return list<PrintingView> */
    private function printingsOf(string $code): array
    {
        /** @var list<PrintingView> $printings */
        $printings = static::getContainer()->get(QueryBus::class)->ask(new GetSetPrintings($this->sets[$code]));

        return $printings;
    }

    public function test_beta_and_normal_versions_get_their_own_expansion(): void
    {
        $this->syncFollowAndRefresh();

        $links = static::getContainer()->get(SetMarketLinkRepository::class);
        $main = $links->get($this->sets['CPD']);
        $beta = $links->get($this->sets['CPD'], 'beta');
        $promo = $links->get($this->sets['CPP']);
        self::assertNotNull($main);
        self::assertNotNull($beta);
        self::assertNotNull($promo);
        self::assertSame([9231, MappingOrigin::Heuristic], [$main->expansionId(), $main->origin()]);
        self::assertSame([9230, MappingOrigin::Heuristic], [$beta->expansionId(), $beta->origin()]);
        self::assertSame([9232, MappingOrigin::Heuristic], [$promo->expansionId(), $promo->origin()]);

        $this->client->request('GET', '/api/admin/pricing/sets/'.$this->sets['CPD']);
        self::assertResponseStatusCodeSame(200);
        /** @var list<array{edition: string, expansionId: int|null}> $editions */
        $editions = $this->responseJson()['editions'];
        self::assertSame(['beta' => 9230], array_column($editions, 'expansionId', 'edition'));
    }

    public function test_every_version_is_priced_from_the_fields_of_its_rarity(): void
    {
        $this->syncFollowAndRefresh();

        $mappings = static::getContainer()->get(PriceMappingRepository::class);
        $printings = $this->printingsOf('CPD');
        foreach ($printings as $printing) {
            self::assertNotNull($mappings->ofPrinting($printing->printingId), $printing->number.' '.$printing->finish.' has no mapping');
        }

        $expected = [
            'CPD 001 beta' => 20,
            'CPD 002 normal' => 150,
            'CPD 007 normal' => 300,
            'CPD 007 beta' => 900,
            'CPD 003 normal' => 5,
            'CPP 001 normal' => 500,
        ];
        $byKey = [];
        foreach (['CPD', 'CPP'] as $code) {
            foreach ($this->printingsOf($code) as $printing) {
                $byKey[$code.' '.$printing->number.' '.$printing->finish] = $printing->printingId;
            }
        }
        $prices = static::getContainer()->get(PriceRepository::class)->latestFor(array_values($byKey));
        foreach ($expected as $key => $trend) {
            self::assertArrayHasKey($key, $byKey);
            self::assertArrayHasKey($byKey[$key], $prices, $key.' has no price');
            self::assertSame($trend, $prices[$byKey[$key]]->price->trend, $key);
        }
    }
}
