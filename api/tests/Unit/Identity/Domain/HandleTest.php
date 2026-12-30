<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\Exception\InvalidHandle;
use App\Identity\Domain\Handle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HandleTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function validHandles(): iterable
    {
        yield 'word' => ['etoily'];
        yield 'with a dash and a digit' => ['jean-2'];
        yield 'shortest' => ['abc'];
        yield 'longest' => [str_repeat('a', 30)];
        yield 'digits only' => ['007'];
    }

    #[DataProvider('validHandles')]
    public function test_a_valid_handle_is_kept_as_is(string $value): void
    {
        self::assertSame($value, Handle::fromString($value)->toString());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidHandles(): iterable
    {
        yield 'too short' => ['ab'];
        yield 'too long' => [str_repeat('a', 31)];
        yield 'leading dash' => ['-jean'];
        yield 'trailing dash' => ['jean-'];
        yield 'double dash' => ['je--an'];
        yield 'uppercase' => ['Jean'];
        yield 'accent' => ['jé'];
        yield 'space' => ['jean dupont'];
        yield 'trailing newline' => ["jean\n"];
        yield 'empty' => [''];
        yield 'reserved admin' => ['admin'];
        yield 'reserved u' => ['u'];
        yield 'reserved support' => ['support'];
        yield 'reserved api' => ['api'];
        yield 'reserved compte' => ['compte'];
        yield 'reserved extensions' => ['extensions'];
        yield 'reserved connexion' => ['connexion'];
        yield 'reserved inscription' => ['inscription'];
        yield 'reserved moi' => ['moi'];
        yield 'reserved classeur' => ['classeur'];
        yield 'reserved aide' => ['aide'];
    }

    #[DataProvider('invalidHandles')]
    public function test_an_invalid_handle_is_rejected(string $value): void
    {
        $this->expectException(InvalidHandle::class);

        Handle::fromString($value);
    }

    public function test_equality_compares_values(): void
    {
        self::assertTrue(Handle::fromString('jean')->equals(Handle::fromString('jean')));
        self::assertFalse(Handle::fromString('jean')->equals(Handle::fromString('jean-2')));
    }

    public function test_a_stored_handle_is_loaded_even_if_the_rules_have_changed_since(): void
    {
        // A word reserved after the account took it must not make the account unloadable.
        self::assertSame('admin', Handle::fromStorage('admin')->toString());
        self::assertTrue(Handle::fromStorage('jean')->equals(Handle::fromString('jean')));
    }
}
