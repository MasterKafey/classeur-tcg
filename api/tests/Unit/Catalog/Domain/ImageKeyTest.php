<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Domain;

use App\Catalog\Domain\Exception\InvalidImageKey;
use App\Catalog\Domain\ImageKey;
use PHPUnit\Framework\TestCase;

final class ImageKeyTest extends TestCase
{
    public function test_a_card_key_and_a_printing_key_are_valid(): void
    {
        ImageKey::assertValid('yugioh/MAMO/001.jpg');
        ImageKey::assertValid('yugioh/MAMO/001-EA.jpg');
        ImageKey::assertValid('yugioh/MAMO/h-1a2b3c4d-QCSR.jpg');
        $this->expectNotToPerformAssertions();
    }

    public function test_a_file_name_of_sixteen_characters_is_valid_and_seventeen_is_not(): void
    {
        ImageKey::assertValid('yugioh/MAMO/'.str_repeat('a', 16).'.jpg');

        $this->expectException(InvalidImageKey::class);
        ImageKey::assertValid('yugioh/MAMO/'.str_repeat('a', 17).'.jpg');
    }
}
