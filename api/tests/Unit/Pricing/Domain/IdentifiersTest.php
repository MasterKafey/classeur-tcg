<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Domain;

use App\Pricing\Domain\DailyPrice;
use App\Pricing\Domain\Matching\PrintingToMatch;
use App\Pricing\Domain\Price;
use App\Pricing\Domain\SetMarketLink;
use PHPUnit\Framework\TestCase;

final class IdentifiersTest extends TestCase
{
    public function test_a_daily_price_is_keyed_by_lowercase_printing_and_midnight_of_its_day(): void
    {
        $daily = new DailyPrice('0197C4E0-0000-7000-8000-00000000ABCD', new \DateTimeImmutable('2026-12-20 13:45:10'), new Price(null, null, 1, null, null, null));

        self::assertSame('0197c4e0-0000-7000-8000-00000000abcd', $daily->printingId);
        self::assertSame('2026-12-20 00:00:00', $daily->date->format('Y-m-d H:i:s'));
    }

    public function test_a_printing_to_match_has_a_lowercase_identifier(): void
    {
        $printing = new PrintingToMatch('0197C4E0-0000-7000-8000-00000000ABCD', 'card', 'Name', 'C', 10, 'normal');

        self::assertSame('0197c4e0-0000-7000-8000-00000000abcd', $printing->printingId);
    }

    public function test_a_set_link_has_a_lowercase_set_identifier(): void
    {
        self::assertSame('0197c4e0-0000-7000-8000-00000000abcd', SetMarketLink::manual('0197C4E0-0000-7000-8000-00000000ABCD', 5)->setId());
    }
}
