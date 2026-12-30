<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure;

use App\Catalog\Infrastructure\Persistence\Doctrine\SearchText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SearchTextTest extends TestCase
{
    #[DataProvider('names')]
    public function test_normalize_keeps_letters_and_digits_without_case_or_accents(string $text, string $expected): void
    {
        self::assertSame($expected, SearchText::normalize($text));
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function names(): iterable
    {
        yield ["Structure Deck: Spellcaster's Judgment", 'structuredeckspellcastersjudgment'];
        yield ['EX Île des Dragons', 'exiledesdragons'];
        yield ['Tempête Céleste', 'tempeteceleste'];
        yield ['Cœur & Æther', 'coeuraether'];
        yield ['Magic × Duel Masters', 'magicduelmasters'];
        yield ['.* %_', ''];
    }

    #[DataProvider('codes')]
    public function test_code_key_drops_the_leading_zeros_of_numbers(string $code, string $expected): void
    {
        self::assertSame($expected, SearchText::codeKey($code));
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function codes(): iterable
    {
        yield ['SD06', 'sd6'];
        yield ['sd 6', 'sd6'];
        yield ['P001', 'p1'];
        yield ['SD10', 'sd10'];
        yield ['2018SM-FR', '2018smfr'];
        yield ['SD0', 'sd0'];
        yield ['SIT-TG', 'sittg'];
    }

    public function test_alias_keys_hold_each_code_key_once_between_spaces(): void
    {
        self::assertSame(' ldd ldb ', SearchText::aliasKeys(['LDD', 'ldb', 'L-DD']));
        self::assertSame(' sd6 ', SearchText::aliasKeys(['SD06']));
        self::assertSame('', SearchText::aliasKeys([]));
        self::assertSame('', SearchText::aliasKeys(['--']));
    }
}
