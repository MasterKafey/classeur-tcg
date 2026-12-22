<?php

declare(strict_types=1);

namespace App\Tests\Collection;

use App\Catalog\Application\Query\PrintingView;

/**
 * A small catalogue for the Collection application tests: set MAMO (cards 001 in C and SR, 002 in C)
 * and set AAAA (card 001 in UR).
 */
final class CollectionCatalogFixture
{
    public const SET = '0190b000-0000-7000-8000-000000000001';
    public const OTHER_SET = '0190b000-0000-7000-8000-000000000002';
    public const CARD_1 = '0190c000-0000-7000-8000-000000000001';
    public const CARD_2 = '0190c000-0000-7000-8000-000000000002';
    public const OTHER_CARD = '0190c000-0000-7000-8000-000000000003';
    public const P1_C = '0190d000-0000-7000-8000-000000000001';
    public const P1_SR = '0190d000-0000-7000-8000-000000000002';
    public const P2_C = '0190d000-0000-7000-8000-000000000003';
    public const OTHER_P1_UR = '0190d000-0000-7000-8000-000000000004';

    public static function catalog(): StubCatalogQueryBus
    {
        $catalog = new StubCatalogQueryBus();
        $catalog->addSet(self::SET);
        $catalog->addSet(self::OTHER_SET);
        $catalog->addPrinting(self::printing(self::P1_C, self::CARD_1, self::SET, 'MAMO', '001', 'C', 'normal'));
        $catalog->addPrinting(self::printing(self::P1_SR, self::CARD_1, self::SET, 'MAMO', '001', 'SR', 'foil'));
        $catalog->addPrinting(self::printing(self::P2_C, self::CARD_2, self::SET, 'MAMO', '002', 'C', 'normal'));
        $catalog->addPrinting(self::printing(self::OTHER_P1_UR, self::OTHER_CARD, self::OTHER_SET, 'AAAA', '001', 'UR', 'foil'));

        return $catalog;
    }

    /**
     * @return array{printingId: string, cardId: string, number: string, rarityCode: string, rarityShortLabel: string, quantity: int, finish: string, cardNames: array<string, string>}
     */
    public static function line(string $printingId, string $cardId, string $number, string $rarityCode, int $quantity): array
    {
        return [
            'printingId' => $printingId,
            'cardId' => $cardId,
            'number' => $number,
            'rarityCode' => $rarityCode,
            'rarityShortLabel' => $rarityCode,
            'quantity' => $quantity,
            'finish' => 'normal',
            'cardNames' => ['en' => 'Card '.$number],
        ];
    }

    private static function printing(string $id, string $cardId, string $setId, string $setCode, string $number, string $rarity, string $finish): PrintingView
    {
        return new PrintingView($id, $cardId, $setId, 'yugioh', $setCode, 'Set '.$setCode, $number, ['en' => 'Card '.$number], $rarity, 'Rarity '.$rarity, $rarity, $finish, 0);
    }
}
