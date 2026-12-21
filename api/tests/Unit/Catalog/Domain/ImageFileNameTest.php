<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Domain;

use App\Catalog\Domain\ImageFileName;
use PHPUnit\Framework\TestCase;

final class ImageFileNameTest extends TestCase
{
    public function test_a_plain_number_is_its_own_file_name(): void
    {
        self::assertSame('001', ImageFileName::forNumber('001'));
        self::assertSame('CLB-662', ImageFileName::forNumber('CLB-662'));
    }

    public function test_a_number_with_a_symbol_is_hashed_and_distinct_from_another(): void
    {
        self::assertMatchesRegularExpression('/\Ah-[0-9a-f]{8}\z/', ImageFileName::forNumber('7★'));
        self::assertNotSame(ImageFileName::forNumber('7†'), ImageFileName::forNumber('7★'));
        self::assertSame(ImageFileName::forNumber('7★'), ImageFileName::forNumber('7★'));
    }

    public function test_a_number_longer_than_ten_characters_is_hashed(): void
    {
        self::assertMatchesRegularExpression('/\Ah-[0-9a-f]{8}\z/', ImageFileName::forNumber('12345678901'));
        self::assertSame('1234567890', ImageFileName::forNumber('1234567890'));
    }
}
