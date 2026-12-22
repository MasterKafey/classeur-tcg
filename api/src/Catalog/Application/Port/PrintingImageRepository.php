<?php

declare(strict_types=1);

namespace App\Catalog\Application\Port;

use App\Catalog\Domain\PrintingId;
use App\Catalog\Domain\SetId;

/**
 * The image of each printing (the artwork of one rarity of a card), kept apart from the card aggregate:
 * a printing without a row has never been attempted.
 */
interface PrintingImageRepository
{
    /**
     * Stores the image key of the printing and clears its last attempt.
     */
    public function attach(PrintingId $id, string $imageKey): void;

    /**
     * Notes a failed or empty download at $at; an image key already stored stays.
     */
    public function recordAttempt(PrintingId $id, \DateTimeImmutable $at): void;

    /**
     * @return array<string, string> image key by printing id, for the printings of the set that have one
     */
    public function imageKeysOfSet(SetId $set): array;

    /**
     * @return list<PrintingId>
     */
    public function printingsWithoutImage(SetId $set): array;

    /**
     * Among $sets, the Yu-Gi-Oh! sets with at least one printing without image that has no row
     * or whose last attempt is older than $staleBefore.
     *
     * @param list<SetId> $sets
     *
     * @return list<SetId>
     */
    public function setIdsWithMissingPrintingImages(array $sets, \DateTimeImmutable $staleBefore): array;
}
