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

final class PokemonDemoSyncTest extends CatalogApiTestCase
{
    /** @return list<PrintingView> */
    private function syncDemo(): array
    {
        $bus = static::getContainer()->get(CommandBus::class);
        $bus->dispatch(new SyncSetList('pokemon'));
        $set = static::getContainer()->get(SetRepository::class)->findByCode(GameCode::fromString('pokemon'), 'PKD');
        self::assertNotNull($set);
        $bus->dispatch(new ForceSetSync($set->id()->toString()));

        $set = static::getContainer()->get(SetRepository::class)->findByCode(GameCode::fromString('pokemon'), 'PKD');
        self::assertNotNull($set);
        self::assertSame(SetStatus::Ready, $set->status());
        self::assertSame(6, $set->declaredCardCount());

        /** @var list<PrintingView> $printings */
        $printings = static::getContainer()->get(QueryBus::class)->ask(new GetSetPrintings($set->id()->toString()));

        return $printings;
    }

    /** @return list<array{string, string, ?int}> */
    private function versions(string $number): array
    {
        $rows = [];
        foreach ($this->syncDemo() as $p) {
            if ($p->number === $number) {
                $rows[] = [$p->rarityCode, $p->finish, $p->cardmarketId];
            }
        }

        return $rows;
    }

    public function test_the_sync_gives_six_cards_and_a_ready_set(): void
    {
        $numbers = array_unique(array_map(static fn (PrintingView $p): string => $p->number, $this->syncDemo()));
        sort($numbers);

        self::assertSame(['001', '002', '003', '004', '005', 'TG01'], $numbers);
    }

    public function test_a_card_has_one_version_per_finish_with_its_own_cardmarket_product(): void
    {
        self::assertEqualsCanonicalizing([
            ['U', 'normal', 2990002],
            ['U', 'reverse', 2990002],
            ['U', 'pokeball', 2990102],
            ['U', 'masterball', 2990202],
        ], $this->versions('002'));
    }

    public function test_a_holo_only_card_has_a_single_normal_version(): void
    {
        self::assertSame([['RR', 'normal', 2990003]], $this->versions('003'));
    }

    public function test_the_holo_cosmos_version_of_a_holo_card(): void
    {
        self::assertEqualsCanonicalizing([
            ['R', 'normal', 2990004],
            ['R', 'reverse', 2990004],
            ['R', 'cosmos', 2990104],
        ], $this->versions('004'));
    }

    public function test_the_games_come_in_the_order_yugioh_magic_pokemon_cyberpunk(): void
    {
        $this->loginAsMember();

        $this->client->request('GET', '/api/catalog/games');

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['yugioh', 'magic', 'pokemon', 'cyberpunk'], array_column($this->responseList(), 'code'));
        self::assertContains(['code' => 'pokemon', 'name' => 'Pokémon'], $this->responseList());
    }
}
