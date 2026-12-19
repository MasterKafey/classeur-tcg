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
        $address = str_repeat('a', 180 - \strlen('@exemple.fr')).'@exemple.fr';

        self::assertSame(180, \strlen($address));
        self::assertSame($address, Email::fromString($address)->toString());
    }

    public function test_it_rejects_181_characters(): void
    {
        $address = str_repeat('a', 181 - \strlen('@exemple.fr')).'@exemple.fr';

        $this->expectException(InvalidEmail::class);

        Email::fromString($address);
    }

    public function test_equality_ignores_case_and_spaces(): void
    {
        self::assertTrue(Email::fromString('A@b.fr')->equals(Email::fromString(' a@B.fr ')));
        self::assertFalse(Email::fromString('a@b.fr')->equals(Email::fromString('c@b.fr')));
    }
}
