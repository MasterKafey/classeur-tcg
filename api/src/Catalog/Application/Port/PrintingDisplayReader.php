<?php

declare(strict_types=1);

namespace App\Catalog\Application\Port;

use App\Catalog\Application\Query\PrintingDisplayView;
use App\Catalog\Domain\PrintingId;

/**
 * Read side: how printings are shown (card, set, rarity, image), whatever their state.
 */
interface PrintingDisplayReader
{
    /**
     * The known printings among $ids, keyed by printing identifier; unknown ids are absent. One query.
     *
     * @param list<PrintingId> $ids
     *
     * @return array<string, PrintingDisplayView>
     */
    public function displays(array $ids): array;
}
