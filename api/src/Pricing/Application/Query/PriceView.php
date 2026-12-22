<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

use App\Pricing\Domain\DailyPrice;

/**
 * One day's Cardmarket price of a printing, in euro cents (null when Cardmarket gives nothing). The reference is
 * the amount a printing is worth: trend, else 30-day average, else average.
 */
final readonly class PriceView
{
    public function __construct(
        public string $date,
        public ?int $avg,
        public ?int $low,
        public ?int $trend,
        public ?int $avg1,
        public ?int $avg7,
        public ?int $avg30,
        public ?int $reference,
    ) {
    }

    public static function fromDailyPrice(DailyPrice $daily): self
    {
        $price = $daily->price;

        return new self(
            $daily->date->format('Y-m-d'),
            $price->avg,
            $price->low,
            $price->trend,
            $price->avg1,
            $price->avg7,
            $price->avg30,
            $price->reference(),
        );
    }
}
