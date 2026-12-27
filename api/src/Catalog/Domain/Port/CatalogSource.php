<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Exception\InvalidSourceData;

/**
 * Where a game's sets and cards come from. Only the synchronisation calls it, never a user request.
 */
interface CatalogSource
{
    /**
     * @return list<SourceSet>
     *
     * @throws CatalogSourceUnavailable
     * @throws InvalidSourceData
     */
    public function listSets(): array;

    /**
     * @return list<SourceCard>
     *
     * @throws CatalogSourceUnavailable
     * @throws InvalidSourceData
     */
    public function fetchSet(SourceSet|string $sourceRef, string $code): array;

    /**
     * Whether each set keeps one source reference of its own over time (a stable id, never shared by two sets).
     * When it does, the set list finds a known set by its reference first, so that a code derived from mutable data
     * can change at the source without creating a second set. When it does not (the reference is a name, mutable and
     * shared by several codes), the set list finds a known set by its code only.
     */
    public function hasStableSetRefs(): bool;

    /** Absolute URL of the card's image on the source. */
    public function imageUrl(SourceCard|string $sourceCardId): string;
}
