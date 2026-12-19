<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\Exception\InvalidPassword;
use App\Identity\Domain\PlainPassword;
use PHPUnit\Framework\TestCase;

final class PlainPasswordTest extends TestCase
{
    public function test_it_rejects_nine_characters(): void
    {
        $this->expectException(InvalidPassword::class);

        PlainPassword::fromString(str_repeat('a', 9));
    }

    public function test_it_accepts_ten_characters(): void
    {
        self::assertSame(str_repeat('a', 10), PlainPassword::fromString(str_repeat('a', 10))->toString());
    }

    public function test_it_accepts_4096_characters(): void
    {
        self::assertSame(4096, \strlen(PlainPassword::fromString(str_repeat('a', 4096))->toString()));
    }

    public function test_it_rejects_4097_characters(): void
    {
        $this->expectException(InvalidPassword::class);

        PlainPassword::fromString(str_repeat('a', 4097));
    }

    public function test_length_counts_characters_not_bytes(): void
    {
        self::assertSame(str_repeat('é', 10), PlainPassword::fromString(str_repeat('é', 10))->toString());
        self::assertSame(4096, mb_strlen(PlainPassword::fromString(str_repeat('é', 4096))->toString()));
    }

    public function test_five_multibyte_characters_are_too_short(): void
    {
        $this->expectException(InvalidPassword::class);

        PlainPassword::fromString(str_repeat('é', 5));
    }

    public function test_it_is_not_trimmed(): void
    {
        self::assertSame('          ', PlainPassword::fromString('          ')->toString());
    }
}
