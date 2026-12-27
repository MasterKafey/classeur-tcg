<?php

declare(strict_types=1);

namespace App\Catalog\Application\Port;

use App\Catalog\Application\Query\SetCoverView;

/**
 * Read side: the printings that stand for a set on its tile.
 */
interface SetCoverReader
{
    /**
     * At most three printings with an image per ready set, owned first, then rarer, then lower card number
     * (compared as text), then by printing identifier. A set without cover is absent. One query.
     *
     * @param list<string> $setIds
     * @param list<string> $ownedPrintingIds
     *
     * @return array<string, list<SetCoverView>> by set identifier
     */
    public function covers(array $setIds, array $ownedPrintingIds): array;
}
