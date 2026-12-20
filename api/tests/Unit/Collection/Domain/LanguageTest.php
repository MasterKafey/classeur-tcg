<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Domain;

use App\Collection\Domain\Exception\InvalidLanguage;
use App\Collection\Domain\Language;
use PHPUnit\Framework\TestCase;

final class LanguageTest extends TestCase
{
    public function test_a_language_is_read_from_its_code(): void
    {
        self::assertSame(Language::German, Language::fromString('de'));
        self::assertSame(Language::Portuguese, Language::fromString('pt'));
    }

    public function test_an_unknown_language_is_invalid(): void
    {
        $this->expectException(InvalidLanguage::class);

        Language::fromString('jp');
    }
}
