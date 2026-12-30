<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Port;

use App\Pricing\Domain\SetMarketLink;

/**
 * The links of each set: one for its main group (edition null), and one per separate edition.
 */
interface SetMarketLinkRepository
{
    /**
     * @param string|null $edition null for the main group
     */
    public function get(string $setId, ?string $edition = null): ?SetMarketLink;

    /**
     * Creates or replaces the link of the set for the link's edition.
     */
    public function save(SetMarketLink $link): void;

    /**
     * Removes the link of the set for this edition, whatever its origin; harmless when there is none. The links of
     * the other editions stay.
     *
     * @param string|null $edition null for the main group
     */
    public function remove(string $setId, ?string $edition = null): void;

    /**
     * @return list<SetMarketLink> every link of the set: the main group first, then the editions alphabetically
     */
    public function ofSet(string $setId): array;
}
