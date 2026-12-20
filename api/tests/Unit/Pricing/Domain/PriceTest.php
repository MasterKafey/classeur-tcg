<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Domain;

use App\Pricing\Domain\Exception\InvalidPrice;
use App\Pricing\Domain\Price;
use PHPUnit\Framework\TestCase;

final class PriceTest extends TestCase
{
    public function test_from_euros_converts_to_cents_and_drops_missing_non_numeric_or_negative_values(): void
    {
        $price = Price::fromEuros(0.02, null, '1.5', -1, 'abc', 12.345);

        self::assertSame(2, $price->avg);
        self::assertNull($price->low);
        self::assertSame(150, $price->trend);
        self::assertNull($price->avg1);
        self::assertNull($price->avg7);
        self::assertSame(1235, $price->avg30);
    }

    public function test_zero_is_a_price_and_other_types_are_dropped(): void
    {
        $price = Price::fromEuros(0, '0', true, [], \INF, '  ');

        self::assertSame(0, $price->avg);
        self::assertSame(0, $price->low);
        self::assertNull($price->trend);
        self::assertNull($price->avg1);
        self::assertNull($price->avg7);
        self::assertNull($price->avg30);
    }

    public function test_a_negative_amount_rounding_to_zero_is_dropped_not_turned_into_a_free_card(): void
    {
        $price = Price::fromEuros(-0.004, '-0.001', -0.0, '-0', 0.004, null);

        self::assertNull($price->avg);
        self::assertNull($price->low);
        self::assertSame(0, $price->trend, 'negative zero is zero, not a negative amount');
        self::assertSame(0, $price->avg1);
        self::assertSame(0, $price->avg7);
    }

    public function test_a_negative_amount_is_refused(): void
    {
        $this->expectException(InvalidPrice::class);

        new Price(null, null, -1, null, null, null);
    }

    public function test_every_negative_amount_is_refused(): void
    {
        foreach ([[-1, null, null, null, null, null], [null, -1, null, null, null, null], [null, null, null, -1, null, null], [null, null, null, null, -1, null], [null, null, null, null, null, -1]] as $amounts) {
            try {
                new Price(...$amounts);
                self::fail('InvalidPrice expected');
            } catch (InvalidPrice) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_reference_is_trend_then_avg30_then_avg(): void
    {
        self::assertSame(300, (new Price(100, 50, 300, null, null, 200))->reference());
        self::assertSame(200, (new Price(100, 50, null, null, null, 200))->reference());
        self::assertSame(100, (new Price(100, 50, null, 10, 20, null))->reference());
        self::assertNull((new Price(null, 50, null, 10, 20, null))->reference());
        self::assertSame(0, (new Price(100, null, 0, null, null, 200))->reference());
    }
}
