<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

/**
 * The worth of a set of holdings on one day, in euro cents.
 */
final readonly class ValuePoint
{
    public function __construct(
        public string $date,
        public int $valueCents,
    ) {
    }
}
