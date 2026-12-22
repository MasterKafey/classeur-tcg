<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\RarityCode;

/**
 * Where the images of the printings of a game come from (one image per card and rarity), when the game has any.
 */
interface PrintingImageSource
{
    /**
     * The absolute URL of an image for each rarity of a card in a set; a rarity without an image is left out.
     * Fails with the Application's ImageUnavailable (the Domain cannot name it) when the source does not answer
     * or answers something unreadable.
     *
     * @param list<RarityCode> $rarities
     *
     * @return array<string, string> rarity code => image URL
     */
    public function imageUrls(string $setCode, string $englishName, array $rarities): array;
}
