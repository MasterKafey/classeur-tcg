<?php

declare(strict_types=1);

namespace App\Identity\Application\Query;

/**
 * The language a user collects their cards in (fr, en, de, it, es, pt), for the other contexts: French cards follow
 * the numbering of the French editions.
 */
final readonly class GetCardLanguage
{
    public function __construct(public string $userId)
    {
    }
}
