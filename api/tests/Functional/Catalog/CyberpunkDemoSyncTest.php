<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use App\Catalog\Application\Command\ForceSetSync;
use App\Catalog\Application\Command\SyncSetList;
use App\Catalog\Application\Query\GetSetPrintings;
use App\Catalog\Application\Query\PrintingView;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\SetStatus;
use App\Shared\Application\CommandBus;
use App\Shared\Application\QueryBus;

final class CyberpunkDemoSyncTest extends CatalogApiTestCase
{
    /** @return list<PrintingView> */
    private function syncDemo(): array
    {
        $bus = static::getContainer()->get(CommandBus::class);
        $bus->dispatch(new SyncSetList('cyberpunk'));
        $set = static::getContainer()->get(SetRepository::class)->findByCode(GameCode::fromString('cyberpunk'), 'CPD');
        self::assertNotNull($set);
        $bus->dispatch(new ForceSetSync($set->id()->toString()));

        $set = static::getContainer()->get(SetRepository::class)->findByCode(GameCode::fromString('cyberpunk'), 'CPD');
        self::assertNotNull($set);
        self::assertSame(SetStatus::Ready, $set->status());
        self::assertSame(7, $set->declaredCardCount());

        /** @var list<PrintingView> $printings */
        $printings = static::getContainer()->get(QueryBus::class)->ask(new GetSetPrintings($set->id()->toString()));

        return $printings;
    }

    /**
     * @param list<PrintingView> $printings
     *
     * @return list<array{string, string}>
     */
    private static function versions(array $printings, string $number): array
    {
        $rows = [];
        foreach ($printings as $p) {
            if ($p->number === $number) {
                $rows[] = [$p->rarityCode, $p->finish];
            }
        }

        return $rows;
    }

    public function test_the_sync_gives_seven_cards_with_their_versions_and_a_ready_set(): void
    {
        $printings = $this->syncDemo();
        $numbers = array_values(array_unique(array_map(static fn (PrintingView $p): string => $p->number, $printings)));
        sort($numbers);

        self::assertSame(['001', '002', '003', '004A', '005', '006', '007'], $numbers);
        self::assertEqualsCanonicalizing([['C', 'normal'], ['C', 'beta']], self::versions($printings, '001'));
        self::assertEqualsCanonicalizing([['IL', 'normal'], ['IL', 'beta']], self::versions($printings, '007'));
        self::assertSame([['S', 'normal']], self::versions($printings, '005'));
    }

    public function test_a_printing_has_no_cardmarket_link(): void
    {
        $printingId = null;
        foreach ($this->syncDemo() as $p) {
            if ('001' === $p->number && 'normal' === $p->finish) {
                $printingId = $p->printingId;
            }
        }
        self::assertNotNull($printingId);
        $this->loginAsMember();

        $this->client->request('GET', '/api/catalog/printings/'.$printingId.'/links?language=fr');
        $body = $this->responseJson();

        self::assertResponseStatusCodeSame(200);
        self::assertNull($body['cardmarketUrl']);
        self::assertSame('https://www.ebay.fr/sch/i.html?LH_Sold=1&LH_Complete=1&_nkw=Cyberpunk%20TCG%20Neon%20Courier', $body['ebayUrl']);
    }

    public function test_cyberpunk_comes_after_the_three_other_games(): void
    {
        $this->loginAsMember();

        $this->client->request('GET', '/api/catalog/games');

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['yugioh', 'magic', 'pokemon', 'cyberpunk'], array_column($this->responseList(), 'code'));
        self::assertContains(['code' => 'cyberpunk', 'name' => 'Cyberpunk TCG'], $this->responseList());
    }
}
