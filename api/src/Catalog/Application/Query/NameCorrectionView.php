<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

/**
 * Read model of a proposal: the card it is about, the name now shown in that language, the name proposed.
 */
final readonly class NameCorrectionView
{
    public function __construct(
        public string $id,
        public string $cardId,
        public string $setId,
        public string $setCode,
        public string $cardNumber,
        public string $language,
        public ?string $currentName,
        public ?string $englishName,
        public string $proposedName,
        public string $status,
        public ?string $proposedBy,
        public ?string $proposedByName,
        public string $proposedAt,
        public ?string $decidedAt,
        public ?string $acceptedName,
    ) {
    }
}
