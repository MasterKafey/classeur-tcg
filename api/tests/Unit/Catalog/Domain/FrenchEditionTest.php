<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Domain;

use App\Catalog\Domain\FrenchEdition;
use App\Catalog\Domain\RegionalCodes;
use App\Catalog\Domain\RegionalNumbering;
use PHPUnit\Framework\TestCase;

final class FrenchEditionTest extends TestCase
{
    /** Excerpt of the verified numbering of SDK: DDK-F002 is SDK-003 (SDK-002 Hitotsu-Me Giant is not in DDK). */
    private static function sdk(): ?FrenchEdition
    {
        return FrenchEdition::of(
            'SDK',
            RegionalCodes::fromArray(['fr' => 'DDK', 'it' => 'MIK']),
            RegionalNumbering::fromArray([
                'DDK-F' => ['001' => '001', '002' => '003', '012' => '013'],
                'MIK-I' => ['001' => '001', '002' => '002'],
            ]),
        );
    }

    public function test_gives_the_french_number_of_a_card_as_printed_after_the_code(): void
    {
        $edition = self::sdk();

        self::assertNotNull($edition);
        self::assertSame('DDK', $edition->code());
        self::assertSame('F012', $edition->numberOf('013'), 'Terra the Terrible');
        self::assertSame('DDK-F012', $edition->printedCodeOf('013'));
        self::assertSame('F002', $edition->numberOf('003'));
    }

    public function test_a_card_absent_from_the_french_edition_has_no_french_number(): void
    {
        $edition = self::sdk();

        self::assertNotNull($edition);
        self::assertNull($edition->numberOf('002'), 'Hitotsu-Me Giant');
        self::assertNull($edition->printedCodeOf('002'));
        self::assertSame(['001' => 'F001', '003' => 'F002', '013' => 'F012'], $edition->numbers());
    }

    public function test_the_set_code_is_the_french_code_when_no_other_is_known(): void
    {
        $edition = FrenchEdition::of('MRD', RegionalCodes::none(), RegionalNumbering::fromArray(['MRD-F' => ['001' => '001'], 'MRD-E' => ['001' => '001']]));

        self::assertNotNull($edition);
        self::assertSame('MRD-F001', $edition->printedCodeOf('001'));
    }

    public function test_no_french_numbering_is_no_french_edition(): void
    {
        self::assertNull(FrenchEdition::of('LOB', RegionalCodes::fromArray(['fr' => 'LDD', 'it' => 'LDD']), RegionalNumbering::fromArray(['LDD-I' => ['001' => '001']])));
        self::assertNull(FrenchEdition::of('LOB', RegionalCodes::none(), RegionalNumbering::none()));
    }

    public function test_a_french_prefix_of_another_code_is_not_guessed(): void
    {
        self::assertNull(FrenchEdition::of('PSV', RegionalCodes::none(), RegionalNumbering::fromArray(['XYZ-F' => ['001' => '001']])));
    }

    public function test_a_card_listed_twice_in_french_keeps_its_first_french_number(): void
    {
        $edition = FrenchEdition::of('LOB', RegionalCodes::fromArray(['fr' => 'LDD']), RegionalNumbering::fromArray(['LDD-F' => ['010' => '012', '090' => '012']]));

        self::assertNotNull($edition);
        self::assertSame('F010', $edition->numberOf('012'));
    }
}
