<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Domain;

use App\Pricing\Domain\Exception\InvalidSetMarketLink;
use App\Pricing\Domain\MappingOrigin;
use App\Pricing\Domain\SetMarketLink;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SetMarketLinkTest extends TestCase
{
    public function test_a_link_is_manual_or_heuristic_with_a_lower_case_set(): void
    {
        $link = SetMarketLink::manual('0199AAAA-0000-7000-8000-000000000001', 5123);

        self::assertSame('0199aaaa-0000-7000-8000-000000000001', $link->setId());
        self::assertSame(5123, $link->expansionId());
        self::assertTrue($link->isManual());
        self::assertSame(MappingOrigin::Heuristic, SetMarketLink::heuristic('s', 1)->origin());
        self::assertSame(2147483647, SetMarketLink::manual('s', 2147483647)->expansionId());
    }

    public function test_a_link_belongs_to_the_main_group_or_to_a_lower_case_edition(): void
    {
        self::assertNull(SetMarketLink::manual('s', 1)->edition());
        self::assertSame('beta', SetMarketLink::manual('s', 1, 'Beta')->edition());
        self::assertSame('beta', SetMarketLink::heuristic('s', 1, 'BETA')->edition());
    }

    public function test_an_empty_edition_is_refused(): void
    {
        $this->expectException(InvalidSetMarketLink::class);

        SetMarketLink::manual('s', 1, '');
    }

    public function test_an_exact_origin_is_refused(): void
    {
        $this->expectException(InvalidSetMarketLink::class);

        new SetMarketLink('s', 1, MappingOrigin::Exact);
    }

    /** @return iterable<string, array{int}> */
    public static function invalidExpansions(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-3];
        yield 'beyond a 32-bit integer' => [2147483648];
    }

    #[DataProvider('invalidExpansions')]
    public function test_an_expansion_outside_the_positive_integer_bounds_is_refused(int $expansionId): void
    {
        $this->expectException(InvalidSetMarketLink::class);

        SetMarketLink::manual('s', $expansionId);
    }
}
