<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

/**
 * What a quick-entry text is read against, as plain data (cacheable): the cards of a set and the printing of
 * each of their versions.
 */
final readonly class QuickEntryContent
{
    /**
     * @param array<string, array{cardId: string, names: array<string, string>}> $cards     by card number
     * @param array<string, array<string, array<string, string>>>                $printings printing identifiers by number, then rarity code, then finish
     */
    public function __construct(
        public array $cards,
        public array $printings,
    ) {
    }
}
