<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Domain;

use App\Catalog\Domain\Exception\InvalidRarityCode;
use App\Catalog\Domain\RarityCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RarityCodeTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function validCodes(): iterable
    {
        foreach (['C', 'R', 'SR', 'UR', 'EA', 'UTR', 'SCR', 'GR', 'PRSR', 'PSCR', 'QCSR', 'CR', 'STR', 'GMR', 'X-mosaic-rare'] as $code) {
            yield $code => [$code];
        }
    }

    #[DataProvider('validCodes')]
    public function test_it_accepts_known_and_generated_codes(string $code): void
    {
        self::assertSame($code, RarityCode::fromString($code)->toString());
    }

    public function test_a_generated_code_is_the_slug_of_the_label(): void
    {
        self::assertSame('X-mosaic-rare', RarityCode::generatedFrom('Mosaic Rare')?->toString());
        self::assertSame('X-a-b', RarityCode::generatedFrom('--A  &  B--')?->toString());
        self::assertNull(RarityCode::generatedFrom(' && '));
        $forty = str_repeat('a', 40);
        self::assertSame('X-'.$forty, RarityCode::generatedFrom($forty)?->toString(), 'forty characters still fit');
    }

    public function test_a_slug_beyond_forty_characters_is_cut_and_ends_with_a_hash_of_the_label(): void
    {
        $labelA = 'Duel Terminal Normal Parallel Rare With A Very Long Name A';
        $labelB = 'Duel Terminal Normal Parallel Rare With A Very Long Name B';
        $first = RarityCode::generatedFrom($labelA)?->toString();
        $second = RarityCode::generatedFrom($labelB)?->toString();

        self::assertNotNull($first);
        self::assertNotNull($second);
        self::assertSame(42, \strlen($first));
        self::assertSame('X-duel-terminal-normal-parallel-r-'.substr(hash('sha256', $labelA), 0, 8), $first);
        self::assertNotSame($first, $second, 'labels sharing their first 40 characters stay apart');
        self::assertSame($first, RarityCode::generatedFrom($labelA)->toString(), 'stable');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCodes(): iterable
    {
        yield 'empty' => [''];
        yield 'lowercase' => ['sr'];
        yield 'too long' => ['ABCDEF'];
        yield 'generated uppercase' => ['X-Mosaic'];
        yield 'generated empty slug' => ['X-'];
        yield 'space' => ['S R'];
        yield 'trailing newline' => ["SR\n"];
    }

    #[DataProvider('invalidCodes')]
    public function test_it_rejects_malformed_codes(string $code): void
    {
        $this->expectException(InvalidRarityCode::class);

        RarityCode::fromString($code);
    }
}
