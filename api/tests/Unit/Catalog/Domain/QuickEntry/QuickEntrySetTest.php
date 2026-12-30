<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Domain\QuickEntry;

use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Domain\QuickEntry\RejectionReason;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\RegionalNumbering;
use PHPUnit\Framework\TestCase;

final class QuickEntrySetTest extends TestCase
{
    private function set(): QuickEntrySet
    {
        /** @var array<string, list<RarityCode>> $numbers */
        $numbers = ['123' => [RarityCode::fromString('C')], 'CLB-662' => [RarityCode::fromString('R')], '7★' => [RarityCode::fromString('M')]];

        return new QuickEntrySet($numbers, []);
    }

    public function test_number_matching_ignores_case_and_returns_the_set_spelling(): void
    {
        $set = $this->set();

        self::assertSame('CLB-662', $set->numberMatching('clb-662'));
        self::assertSame('CLB-662', $set->numberMatching('CLB-662'));
        self::assertSame('123', $set->numberMatching('123'));
        self::assertSame('7★', $set->numberMatching('7★'));
    }

    public function test_number_matching_is_null_for_an_unknown_number(): void
    {
        self::assertNull($this->set()->numberMatching('999'));
        self::assertNull($this->set()->numberMatching(''));
    }

    private function lob(): QuickEntrySet
    {
        $c = [RarityCode::fromString('C')];

        return new QuickEntrySet(
            ['001' => $c, '004' => $c],
            [],
            code: 'LOB',
            regionalCodes: ['LDD', 'LDB'],
            regionalNumbering: RegionalNumbering::fromArray(['LDD-F' => ['001' => '001', '002' => '004'], 'LOB-G' => ['002' => '004']]),
        );
    }

    public function test_a_printed_code_with_a_verified_regional_numbering_gives_the_set_number(): void
    {
        $set = $this->lob();

        self::assertSame('004', $set->numberOfPrintedCode('ldd', 'f', '002'));
        self::assertSame('004', $set->numberOfPrintedCode('LOB', 'G', '002'), 'the German printing keeps the code but not the numbering');
        self::assertSame(RejectionReason::RegionalNumberUnverified, $set->numberOfPrintedCode('LDD', 'F', '099'), 'a number missing from the list');
    }

    public function test_the_set_code_in_english_or_with_a_two_letter_language_keeps_its_number(): void
    {
        $set = $this->lob();

        self::assertSame('002', $set->numberOfPrintedCode('LOB', '', '002'));
        self::assertSame('002', $set->numberOfPrintedCode('lob', 'EN', '002'));
        self::assertSame('002', $set->numberOfPrintedCode('LOB', 'FR', '002'));
    }

    public function test_a_regional_or_early_european_code_without_a_verified_numbering_is_refused(): void
    {
        $set = $this->lob();

        self::assertSame(RejectionReason::RegionalNumberUnverified, $set->numberOfPrintedCode('LDD', 'I', '001'));
        self::assertSame(RejectionReason::RegionalNumberUnverified, $set->numberOfPrintedCode('LDB', 'P', '001'));
        self::assertSame(RejectionReason::RegionalNumberUnverified, $set->numberOfPrintedCode('LOB', 'E', '001'), 'the European English printing has its own numbering');
    }

    public function test_the_code_of_another_set_is_not_this_sets(): void
    {
        self::assertNull($this->lob()->numberOfPrintedCode('MRD', '', '001'));
        self::assertNull($this->set()->numberOfPrintedCode('LOB', '', '001'), 'a set without a code knows no printed code');
    }

    /** WC4: 001 to 003 in North America, other cards E001 to E003 in Europe (see YgoProDeckSource). */
    private function wc4(?RegionalNumbering $numbering = null): QuickEntrySet
    {
        $p = [RarityCode::fromString('PSCR')];

        return new QuickEntrySet(['001' => $p, '002' => $p, '003' => $p, 'E001' => $p, 'E002' => $p, 'E003' => $p], [], code: 'WC4', regionalNumbering: $numbering);
    }

    public function test_a_european_printing_of_a_set_with_european_cards_reads_their_number(): void
    {
        foreach (['F', 'E', 'D', 'G', 'I', 'S', 'P'] as $language) {
            self::assertSame('E002', $this->wc4()->numberOfPrintedCode('wc4', $language, '002'), $language);
        }
        self::assertSame('002', $this->wc4()->numberOfPrintedCode('WC4', '', '002'), 'without a region letter, the number keeps its meaning');
        self::assertSame('002', $this->wc4()->numberOfPrintedCode('WC4', 'EN', '002'));
        self::assertSame(RejectionReason::RegionalNumberUnverified, $this->wc4()->numberOfPrintedCode('WC4', 'F', '004'));
    }

    public function test_a_verified_regional_numbering_comes_before_the_european_cards(): void
    {
        $set = $this->wc4(RegionalNumbering::fromArray(['WC4-F' => ['001' => '003']]));

        self::assertSame('003', $set->numberOfPrintedCode('WC4', 'F', '001'));
        self::assertSame('E002', $set->numberOfPrintedCode('WC4', 'F', '002'), 'a number the list does not map');
    }
}
