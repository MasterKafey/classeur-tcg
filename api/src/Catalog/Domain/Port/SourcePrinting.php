<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\Finish;
use App\Catalog\Domain\RarityCode;

final readonly class SourcePrinting
{
    /**
     * @param string|null $sourceLabel  the rarity as the source names it (decoded), used to label a rarity created on the fly
     * @param int|null    $cardmarketId product id on Cardmarket of this printing when the source knows it; without
     *                                  it, the printing goes by the id of its card
     */
    public function __construct(
        public RarityCode $rarity,
        public Finish $finish,
        public ?string $sourceLabel = null,
        public ?int $cardmarketId = null,
    ) {
    }
}
