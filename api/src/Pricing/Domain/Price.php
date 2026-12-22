<?php

declare(strict_types=1);

namespace App\Pricing\Domain;

use App\Pricing\Domain\Exception\InvalidPrice;

/**
 * The Cardmarket price guide figures of one printing, in euro cents. Null when Cardmarket gives nothing.
 */
final readonly class Price
{
    /**
     * @throws InvalidPrice when an amount is negative
     */
    public function __construct(
        public ?int $avg,
        public ?int $low,
        public ?int $trend,
        public ?int $avg1,
        public ?int $avg7,
        public ?int $avg30,
    ) {
        foreach ([$avg, $low, $trend, $avg1, $avg7, $avg30] as $amount) {
            if (null !== $amount && $amount < 0) {
                throw new InvalidPrice();
            }
        }
    }

    /**
     * Reads the euro values of a price guide entry. A value that is absent, null, not numeric (a numeric
     * string counts) or negative becomes null; any other one becomes (int) round($euros * 100).
     */
    public static function fromEuros(mixed $avg, mixed $low, mixed $trend, mixed $avg1, mixed $avg7, mixed $avg30): self
    {
        return new self(
            self::cents($avg),
            self::cents($low),
            self::cents($trend),
            self::cents($avg1),
            self::cents($avg7),
            self::cents($avg30),
        );
    }

    /**
     * The amount a printing is worth: the trend, else the 30-day average, else the average (the old site's rule).
     */
    public function reference(): ?int
    {
        return $this->trend ?? $this->avg30 ?? $this->avg;
    }

    private static function cents(mixed $euros): ?int
    {
        if ((!\is_int($euros) && !\is_float($euros) && !\is_string($euros)) || !is_numeric($euros)) {
            return null;
        }
        $euros = (float) $euros;
        // Tested before rounding: a small negative amount (-0.004) would otherwise round to -0, then to a 0 price.
        if ($euros < 0) {
            return null;
        }
        $cents = round($euros * 100);
        if (!is_finite($cents) || $cents > \PHP_INT_MAX) {
            return null;
        }

        return (int) $cents;
    }
}
