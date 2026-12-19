<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\CardLanguage;
use App\Identity\Domain\Exception\InvalidCardLanguage;
use PHPUnit\Framework\TestCase;

final class CardLanguageTest extends TestCase
{
    public function test_it_parses_every_supported_language(): void
    {
        foreach (['fr', 'en', 'de', 'it', 'es', 'pt'] as $code) {
            self::assertSame($code, CardLanguage::fromString($code)->value);
        }
    }

    public function test_it_rejects_an_unknown_language(): void
    {
        $this->expectException(InvalidCardLanguage::class);

        CardLanguage::fromString('jp');
    }
}
