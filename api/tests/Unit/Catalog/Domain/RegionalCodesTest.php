<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Domain;

use App\Catalog\Domain\Exception\InvalidRegionalCodes;
use App\Catalog\Domain\RegionalCodes;
use PHPUnit\Framework\TestCase;

final class RegionalCodesTest extends TestCase
{
    public function test_codes_are_upper_case_trimmed_and_in_a_stable_region_order(): void
    {
        $codes = RegionalCodes::fromArray(['pt' => 'ldb', 'fr' => ' LDD ', 'es' => 'LDD', 'it' => 'LDD']);

        self::assertSame(['fr' => 'LDD', 'it' => 'LDD', 'es' => 'LDD', 'pt' => 'LDB'], $codes->toArray());
        self::assertSame('LDD', $codes->codeFor('fr'));
        self::assertNull($codes->codeFor('de'));
        self::assertSame(['LDD', 'LDB'], $codes->distinctCodes());
    }

    public function test_blank_codes_are_dropped(): void
    {
        self::assertTrue(RegionalCodes::fromArray(['fr' => '  '])->isEmpty());
        self::assertTrue(RegionalCodes::none()->isEmpty());
    }

    public function test_without_drops_the_codes_equal_to_the_given_one(): void
    {
        $codes = RegionalCodes::fromArray(['fr' => 'DDY', 'de' => 'SDY', 'eu' => 'SDY'])->without('sdy');

        self::assertSame(['fr' => 'DDY'], $codes->toArray());
    }

    public function test_equality_ignores_the_order_of_the_input(): void
    {
        self::assertTrue(RegionalCodes::fromArray(['fr' => 'A', 'de' => 'B'])->equals(RegionalCodes::fromArray(['de' => 'B', 'fr' => 'A'])));
        self::assertFalse(RegionalCodes::fromArray(['fr' => 'A'])->equals(RegionalCodes::none()));
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function invalid(): iterable
    {
        yield 'region of three letters' => [['fra' => 'LDD']];
        yield 'upper-case region' => [['FR' => 'LDD']];
        yield 'code with a space' => [['fr' => 'LD D']];
        yield 'code too long' => [['fr' => 'ABCDEFGHIJKLM']];
    }

    /** @param array<string, string> $codes */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid')]
    public function test_invalid_regions_or_codes_are_refused(array $codes): void
    {
        $this->expectException(InvalidRegionalCodes::class);

        RegionalCodes::fromArray($codes);
    }
}
