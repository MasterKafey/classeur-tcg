<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Domain;

use App\Collection\Domain\Exception\InvalidLanguage;
use App\Collection\Domain\Language;
use PHPUnit\Framework\TestCase;

final class LanguageTest extends TestCase
{
    public function test_languages_are_the_six_card_languages(): void
    {
        self::assertSame(['fr', 'en', 'de', 'it', 'es', 'pt'], array_map(static fn (Language $language): string => $language->value, Language::cases()));
        self::assertSame(Language::German, Language::fromString('de'));
    }

    public function test_an_unknown_language_is_invalid(): void
    {
        $this->expectException(InvalidLanguage::class);

        Language::fromString('jp');
    }
}
