<?php

declare(strict_types=1);

namespace App\LegacyImport\Application\Port;

/**
 * A daily price of the old site (table cotes), amounts in euros.
 */
final readonly class LegacyPrice
{
    /**
     * @param string $date Y-m-d
     */
    public function __construct(
        public string $date,
        public string $setCode,
        public string $number,
        public string $rarity,
        public ?float $avg,
        public ?float $low,
        public ?float $trend,
        public ?float $avg1,
        public ?float $avg7,
        public ?float $avg30,
    ) {
    }
}
