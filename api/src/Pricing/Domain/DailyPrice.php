<?php

declare(strict_types=1);

namespace App\Pricing\Domain;

/**
 * The price of one printing on one day (the date of the Cardmarket price guide, Europe/Paris). Keyed by
 * (printingId, date): a printing priced twice the same day keeps the last price.
 */
final readonly class DailyPrice
{
    public string $printingId;
    public \DateTimeImmutable $date;

    public function __construct(string $printingId, \DateTimeImmutable $date, public Price $price)
    {
        $this->printingId = strtolower($printingId);
        $this->date = $date->setTime(0, 0);
    }
}
