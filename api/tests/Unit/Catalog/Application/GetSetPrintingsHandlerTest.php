<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Query\GetSetPrintings;
use App\Catalog\Application\Query\GetSetPrintingsHandler;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;
use App\Tests\Catalog\InMemory\InMemoryCardRepository;
use App\Tests\Catalog\InMemory\InMemoryRarityRepository;
use App\Tests\Catalog\InMemory\InMemorySetRepository;
use PHPUnit\Framework\TestCase;

final class GetSetPrintingsHandlerTest extends TestCase
{
    public function test_printings_of_a_set_come_by_number_then_rarity_order_with_their_sort_order(): void
    {
        $game = GameCode::fromString('yugioh');
        $sets = new InMemorySetRepository();
        $rarities = new InMemoryRarityRepository();
        $rarities->upsertAll($game, new YuGiOhRules()->rarities());
        $cards = new InMemoryCardRepository($sets, $rarities);
        $set = Set::list(SetId::generate(), $game, 'MAMO', 'Magnificent Mavens', null, 2, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $sets->save($set);
        $second = Card::create(CardId::generate(), $set->id(), '002', LocalizedNames::fromArray(['en' => 'Second']), [], '2');
        $second->addPrinting(RarityCode::fromString('SCR'), Finish::Normal);
        $second->addPrinting(RarityCode::fromString('C'), Finish::Normal);
        $first = Card::create(CardId::generate(), $set->id(), '001', LocalizedNames::fromArray(['en' => 'First']), [], '1');
        $first->addPrinting(RarityCode::fromString('UR'), Finish::Normal);
        $first->addPrinting(RarityCode::fromString('R'), Finish::Normal);
        $cards->save($second);
        $cards->save($first);
        $handler = new GetSetPrintingsHandler($cards);

        $views = $handler(new GetSetPrintings($set->id()->toString()));

        self::assertSame(
            [['001', 'R', 20], ['001', 'UR', 40], ['002', 'C', 10], ['002', 'SCR', 60]],
            array_map(static fn ($v): array => [$v->number, $v->rarityCode, $v->raritySortOrder], $views),
        );
    }

    public function test_the_printings_carry_the_cardmarket_id_of_their_card(): void
    {
        $game = GameCode::fromString('yugioh');
        $sets = new InMemorySetRepository();
        $rarities = new InMemoryRarityRepository();
        $cards = new InMemoryCardRepository($sets, $rarities);
        $set = Set::list(SetId::generate(), $game, 'MAMO', 'Magnificent Mavens', null, 2, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $sets->save($set);
        $known = Card::create(CardId::generate(), $set->id(), '001', LocalizedNames::fromArray(['en' => 'Known']), [], '1', 555);
        $known->addPrinting(RarityCode::fromString('C'), Finish::Normal);
        $unknown = Card::create(CardId::generate(), $set->id(), '002', LocalizedNames::fromArray(['en' => 'Unknown']), [], '2');
        $unknown->addPrinting(RarityCode::fromString('C'), Finish::Normal);
        $cards->save($known);
        $cards->save($unknown);

        $views = (new GetSetPrintingsHandler($cards))(new GetSetPrintings($set->id()->toString()));

        self::assertSame([555, null], array_map(static fn ($v): ?int => $v->cardmarketId, $views));
    }

    public function test_an_unknown_or_malformed_set_gives_an_empty_list(): void
    {
        $handler = new GetSetPrintingsHandler(new InMemoryCardRepository(new InMemorySetRepository(), new InMemoryRarityRepository()));

        self::assertSame([], $handler(new GetSetPrintings(SetId::generate()->toString())));
        self::assertSame([], $handler(new GetSetPrintings('nope')));
    }
}
