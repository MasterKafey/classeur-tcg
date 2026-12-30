<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Domain\Set;

/**
 * Read model of a set, as listed by the catalogue and by the other contexts (followed sets).
 */
final readonly class SetSummary
{
    public function __construct(
        public string $id,
        public string $game,
        /** The code printed on the cards (the stored code but for a set added on demand under a code of its own) */
        public string $code,
        public string $name,
        /** Y-m-d */
        public ?string $releaseDate,
        public int $declaredCardCount,
        /** listed | queued | syncing | ready | failed */
        public string $status,
        /** @var array<string, string> codes in other regions differing from the set's own, by region (fr, de...) */
        public array $regionalCodes = [],
        /** The region of the cards of a set added on demand (JP...); null for the sets of the game's own source */
        public ?string $region = null,
    ) {
    }

    public static function fromSet(Set $set): self
    {
        return new self(
            $set->id()->toString(),
            $set->game()->toString(),
            $set->printedCode(),
            $set->name(),
            $set->releaseDate()?->format('Y-m-d'),
            $set->declaredCardCount(),
            $set->status()->value,
            $set->regionalCodes()->toArray(),
            $set->region(),
        );
    }
}
