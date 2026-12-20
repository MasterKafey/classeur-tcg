<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

/**
 * Records $name as the name of the card in $language, kept across synchronisations. The handler returns
 * false, without any write, when it already is the name of that language.
 */
final readonly class ValidateCardName
{
    public function __construct(
        public string $cardId,
        /** a language of LocalizedNames (fr, en, de, it, es, pt) */
        public string $language,
        public string $name,
    ) {
    }
}
