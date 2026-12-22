<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\Finish;
use App\Catalog\Domain\RarityCode;

final readonly class SourcePrinting
{
    /**
     * @param string|null $sourceLabel the rarity as the source names it (decoded), used to label a rarity created on the fly
     */
    public function __construct(
        public RarityCode $rarity,
        public Finish $finish,
        public ?string $sourceLabel = null,
    ) {
    }
}
