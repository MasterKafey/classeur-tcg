<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\InvalidEmail;
use PHPUnit\Framework\TestCase;

final class EmailTest extends TestCase
{
    public function test_it_is_trimmed_and_lowercased(): void
    {
        self::assertSame('jean@exemple.fr', Email::fromString('  Jean@Exemple.FR ')->toString());
    }

    public function test_it_rejects_a_malformed_address(): void
    {
        $this->expectException(InvalidEmail::class);

        Email::fromString('pas-un-mail');
    }

    public function test_it_rejects_an_empty_address(): void
    {
        $this->expectException(InvalidEmail::class);

        Email::fromString('   ');
    }

    public function test_it_accepts_180_characters(): void
    {
        $address = $this->addressOfLength(180);

        self::assertSame(180, \strlen($address));
        self::assertSame($address, Email::fromString($address)->toString());
    }

    public function test_it_rejects_181_characters(): void
    {
        $address = $this->addressOfLength(181);

        $this->expectException(InvalidEmail::class);

        Email::fromString($address);
    }

    private function addressOfLength(int $length): string
    {
        // 64-character local part (the maximum), then labels under 64 characters: 64 + 1 + 55 + 1 + n + 4.
        return str_repeat('a', 64).'@'.str_repeat('x', 55).'.'.str_repeat('y', $length - 125).'.com';
    }

    public function test_equality_ignores_case_and_spaces(): void
    {
        self::assertTrue(Email::fromString('A@b.fr')->equals(Email::fromString(' a@B.fr ')));
        self::assertFalse(Email::fromString('a@b.fr')->equals(Email::fromString('c@b.fr')));
    }
}
