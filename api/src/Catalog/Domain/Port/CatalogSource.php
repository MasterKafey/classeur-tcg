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

    /** Absolute URL of the card's image on the source. */
    public function imageUrl(SourceCard|string $sourceCardId): string;
}
