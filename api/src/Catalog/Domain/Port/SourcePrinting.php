<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\Finish;
use App\Catalog\Domain\RarityCode;

final readonly class SourcePrinting
{
    public function __construct(
        public RarityCode $rarity,
        public Finish $finish,
    ) {
    }
}
