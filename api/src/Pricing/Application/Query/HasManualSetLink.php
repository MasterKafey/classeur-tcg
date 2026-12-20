<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

/**
 * Whether the Cardmarket expansion of the set was chosen by hand (a manual link). Answers a bool.
 */
final readonly class HasManualSetLink
{
    public function __construct(public string $setId)
    {
    }
}
