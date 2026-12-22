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
