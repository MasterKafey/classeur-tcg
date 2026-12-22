<?php

declare(strict_types=1);

namespace App\Pricing\Application\Port;

use App\Pricing\Domain\Price;

/**
 * The figures of one Cardmarket product: the normal fields and the "-foil" fields.
 */
final readonly class GuideEntry
{
    public function __construct(
        public int $productId,
        public Price $normal,
        public Price $foil,
    ) {
    }
}
