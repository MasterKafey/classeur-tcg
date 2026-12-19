<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Domain;

use App\Catalog\Domain\Exception\InvalidLocalizedNames;
use App\Catalog\Domain\LocalizedNames;
use PHPUnit\Framework\TestCase;

final class LocalizedNamesTest extends TestCase
{
    public function test_localized_names_require_english_and_drop_empty_or_unknown_languages(): void
    {
        $names = LocalizedNames::fromArray([
            'en' => 'Dark Magician',
            'fr' => 'Magicien Sombre',
            'de' => '   ',
            'jp' => 'Burakku Majishan',
        ]);

        self::assertSame(['en' => 'Dark Magician', 'fr' => 'Magicien Sombre'], $names->toArray());
        self::assertSame('Magicien Sombre', $names->get('fr'));
        self::assertNull($names->get('de'));
        self::assertNull($names->get('jp'));
    }

    public function test_english_is_required(): void
    {
        $this->expectException(InvalidLocalizedNames::class);

        LocalizedNames::fromArray(['fr' => 'Magicien Sombre']);
    }

    public function test_blank_english_is_rejected(): void
    {
        $this->expectException(InvalidLocalizedNames::class);

        LocalizedNames::fromArray(['en' => ' ', 'fr' => 'Magicien Sombre']);
    }
}
