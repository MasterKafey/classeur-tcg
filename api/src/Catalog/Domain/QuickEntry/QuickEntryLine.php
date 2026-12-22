<?php

declare(strict_types=1);

namespace App\Catalog\Domain\QuickEntry;

use App\Catalog\Domain\Finish;
use App\Catalog\Domain\RarityCode;

/** One recognised piece of quick-entry text: a quantity of one version of a card of the set. */
final readonly class QuickEntryLine
{
    /** Bounds of the quantity of one piece. */
    public const MIN_QUANTITY = 1;
    public const MAX_QUANTITY = 999;

    public function __construct(
        public string $number,
        public RarityCode $rarity,
        public int $quantity,
        public Finish $finish = Finish::Normal,
        /** The piece of text this line was read from, named when the line is refused afterwards. */
        public ?string $token = null,
    ) {
    }
}
