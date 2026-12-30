<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

/**
 * Whether a card has an Extended Art (Ultra Rare with the extended frame, rarity EA) in a set. YGOPRODeck lists that
 * version as a "New" rarity placeholder: it becomes an EA printing only once confirmed here.
 */
interface ExtendedArtConfirmation
{
    /**
     * @throws \RuntimeException when the answer cannot be obtained
     */
    public function confirmsExtendedArt(string $setCode, string $englishName): bool;
}
