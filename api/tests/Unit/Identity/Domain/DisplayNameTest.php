<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\DisplayName;
use App\Identity\Domain\Exception\InvalidDisplayName;
use PHPUnit\Framework\TestCase;

final class DisplayNameTest extends TestCase
{
    public function test_it_is_trimmed(): void
    {
        self::assertSame('Al', DisplayName::fromString(' Al ')->toString());
    }

    public function test_it_rejects_one_character(): void
    {
        $this->expectException(InvalidDisplayName::class);

        DisplayName::fromString('A');
    }

    public function test_it_rejects_one_character_once_trimmed(): void
    {
        $this->expectException(InvalidDisplayName::class);

        DisplayName::fromString('  A  ');
    }

    public function test_it_accepts_40_characters(): void
    {
        self::assertSame(str_repeat('é', 40), DisplayName::fromString(str_repeat('é', 40))->toString());
    }

    public function test_it_rejects_41_characters(): void
    {
        $this->expectException(InvalidDisplayName::class);

        DisplayName::fromString(str_repeat('é', 41));
    }
}
