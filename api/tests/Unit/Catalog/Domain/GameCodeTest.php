<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Domain;

use App\Catalog\Domain\Exception\InvalidGameCode;
use App\Catalog\Domain\GameCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GameCodeTest extends TestCase
{
    public function test_it_accepts_a_valid_code(): void
    {
        self::assertSame('yugioh', GameCode::fromString('yugioh')->toString());
        self::assertTrue(GameCode::fromString('yugioh')->equals(GameCode::fromString('yugioh')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCodes(): iterable
    {
        yield 'uppercase' => ['YuGiOh'];
        yield 'space' => ['yu gi oh'];
        yield 'too short' => ['y'];
        yield 'too long' => [str_repeat('a', 21)];
        yield 'empty' => [''];
        yield 'trailing newline' => ["yugioh\n"];
    }

    #[DataProvider('invalidCodes')]
    public function test_game_code_rejects_uppercase_and_spaces(string $code): void
    {
        $this->expectException(InvalidGameCode::class);

        GameCode::fromString($code);
    }
}
