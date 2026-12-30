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
        public string $code,
        public string $name,
        /** Y-m-d */
        public ?string $releaseDate,
        public int $declaredCardCount,
        /** listed | queued | syncing | ready | failed */
        public string $status,
        /** @var array<string, string> codes in other regions differing from the set's own, by region (fr, de...) */
        public array $regionalCodes = [],
    ) {
    }

    public static function fromSet(Set $set): self
    {
        return new self(
            $set->id()->toString(),
            $set->game()->toString(),
            $set->code(),
            $set->name(),
            $set->releaseDate()?->format('Y-m-d'),
            $set->declaredCardCount(),
            $set->status()->value,
            $set->regionalCodes()->toArray(),
        );
    }
}
