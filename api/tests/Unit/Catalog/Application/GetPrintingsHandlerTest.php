<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Query\GetPrintings;
use App\Catalog\Application\Query\GetPrintingsHandler;
use App\Catalog\Application\Query\PrintingView;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\PrintingId;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;
use App\Tests\Catalog\InMemory\InMemoryCardRepository;
use App\Tests\Catalog\InMemory\InMemoryRarityRepository;
use App\Tests\Catalog\InMemory\InMemorySetRepository;
use PHPUnit\Framework\TestCase;

final class GetPrintingsHandlerTest extends TestCase
{
    public function test_get_printings_maps_details_ignores_unknown_and_malformed_ids(): void
    {
        $game = GameCode::fromString('yugioh');
        $sets = new InMemorySetRepository();
        $rarities = new InMemoryRarityRepository();
        $rarities->upsertAll($game, (new YuGiOhRules())->rarities());
        $cards = new InMemoryCardRepository($sets, $rarities);
        $set = Set::list(SetId::generate(), $game, 'MAMO', 'Magnificent Mavens', null, 1, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $sets->save($set);
        $card = Card::create(CardId::generate(), $set->id(), '034', LocalizedNames::fromArray(['en' => 'Dark Magician', 'fr' => 'Magicien Sombre']), [], '1', 8765);
        $printing = $card->addPrinting(RarityCode::fromString('SCR'), Finish::Foil);
        self::assertNotNull($printing);
        $cards->save($card);
        $handler = new GetPrintingsHandler($cards);

        $views = $handler(new GetPrintings([PrintingId::generate()->toString(), 'nope', $printing->id()->toString(), $printing->id()->toString()]));

        self::assertEquals([new PrintingView(
            $printing->id()->toString(),
            $card->id()->toString(),
            $set->id()->toString(),
            'yugioh',
            'MAMO',
            'Magnificent Mavens',
            '034',
            ['en' => 'Dark Magician', 'fr' => 'Magicien Sombre'],
            'SCR',
            'Rare Secrète',
            'Secrète',
            'foil',
            60,
            8765,
        )], $views);
        self::assertSame([], $handler(new GetPrintings([])));
    }
}
