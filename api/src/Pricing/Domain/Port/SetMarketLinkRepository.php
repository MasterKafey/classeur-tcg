<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Port;

use App\Pricing\Domain\SetMarketLink;

interface SetMarketLinkRepository
{
    public function get(string $setId): ?SetMarketLink;

    /**
     * Creates or replaces the link of the set.
     */
    public function save(SetMarketLink $link): void;

    /**
     * Removes the link of the set, whatever its origin; harmless when there is none.
     */
    public function remove(string $setId): void;
}
