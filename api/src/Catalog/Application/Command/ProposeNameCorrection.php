<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

/**
 * A user proposes $name as the name of the card in $language. The handler returns the proposal's identifier.
 * Nothing changes in the catalogue until an administrator accepts it.
 */
final readonly class ProposeNameCorrection
{
    public function __construct(
        public string $userId,
        public string $cardId,
        /** a language of LocalizedNames (fr, en, de, it, es, pt) */
        public string $language,
        public string $name,
    ) {
    }
}
