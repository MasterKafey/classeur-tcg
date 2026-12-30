<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Domain;

use App\Catalog\Domain\Exception\InvalidRegionalCodes;
use App\Catalog\Domain\RegionalNumbering;
use PHPUnit\Framework\TestCase;

final class RegionalNumberingTest extends TestCase
{
    public function test_a_regional_number_maps_to_the_number_of_the_set(): void
    {
        $numbering = RegionalNumbering::fromArray(['ldd-f' => ['001' => '001', '002' => '004']]);

        self::assertTrue($numbering->has('LDD-F'));
        self::assertTrue($numbering->has('ldd-f'));
        self::assertFalse($numbering->has('LDD-I'));
        self::assertSame('004', $numbering->numberFor('LDD-F', '002'));
        self::assertNull($numbering->numberFor('LDD-F', '999'));
        self::assertNull($numbering->numberFor('DDK-F', '001'));
        self::assertSame(['LDD-F' => ['001' => '001', '002' => '004']], $numbering->toArray());
    }

    public function test_equality_and_emptiness(): void
    {
        self::assertTrue(RegionalNumbering::none()->isEmpty());
        self::assertTrue(RegionalNumbering::fromArray(['A-F' => ['002' => '003', '001' => '001']])->equals(RegionalNumbering::fromArray(['A-F' => ['001' => '001', '002' => '003']])));
        self::assertFalse(RegionalNumbering::fromArray(['A-F' => ['001' => '001']])->equals(RegionalNumbering::none()));
    }

    public function test_a_prefix_without_numbers_is_dropped(): void
    {
        self::assertTrue(RegionalNumbering::fromArray(['A-F' => []])->isEmpty());
    }

    public function test_an_unfit_prefix_is_refused(): void
    {
        $this->expectException(InvalidRegionalCodes::class);

        RegionalNumbering::fromArray(['L D D' => ['001' => '001']]);
    }
}
