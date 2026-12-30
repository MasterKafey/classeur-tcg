<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Exception\InvalidSourceData;
use App\Catalog\Domain\SetOrigin;

/**
 * Where the sets a game's own source does not know are looked up and added on demand (Yu-Gi-Oh!: Yugipedia). The set
 * is found by a user request; its content and its images are then read by the synchronisation only.
 */
interface OnDemandSetSource
{
    public function origin(): SetOrigin;

    /**
     * The sets matching what a user typed (a code such as SK2, or the name of a page): one for a set, several when
     * the code is shared (TKN4), none when nothing matches.
     *
     * @return list<OnDemandSet>
     *
     * @throws CatalogSourceUnavailable
     */
    public function lookUp(string $query): array;

    /**
     * The set of a reference given by lookUp(); null when it no longer names a set with a card list.
     *
     * @throws CatalogSourceUnavailable
     */
    public function find(string $reference): ?OnDemandSet;

    /**
     * The cards of the set: numbers without the code (SK2-001 is 001), names, rarities, a source card id stable
     * across synchronisations.
     *
     * @return list<SourceCard>
     *
     * @throws CatalogSourceUnavailable
     * @throws InvalidSourceData
     */
    public function fetchSet(string $reference, string $printedCode): array;

    /**
     * The absolute URL of an image of each rarity of one number of the set; a rarity without an image is left out.
     * Fails with the Application's ImageUnavailable (the Domain cannot name it) when the source cannot be read.
     *
     * @return array<string, string> rarity code => image URL
     */
    public function imageUrls(string $reference, string $number): array;
}
