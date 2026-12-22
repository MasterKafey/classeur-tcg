<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

/**
 * A batch of the user as the history shows it: its set and each movement described with the catalogue.
 * totalApplied is the sum of the deltas actually applied.
 */
final readonly class BatchView
{
    /**
     * @param string                                                                                                                                                                  $kind      quick_entry | adjustment | undo
     * @param array{id: string, code: string, name: string}|null                                                                                                                      $set
     * @param list<array{printingId: string, number: string, rarityShortLabel: string, rarityCode: string, finish: string, language: string, requestedDelta: int, appliedDelta: int}> $movements in the order they were recorded
     */
    public function __construct(
        public string $id,
        public string $kind,
        /** ATOM */
        public string $createdAt,
        /** ATOM */
        public ?string $undoneAt,
        public ?array $set,
        public int $totalApplied,
        public array $movements,
    ) {
    }
}
