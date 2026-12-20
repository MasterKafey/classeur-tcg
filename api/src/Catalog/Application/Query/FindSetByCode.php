<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

/**
 * The set of $game with this code (case and surrounding spaces ignored), or null.
 */
final readonly class FindSetByCode
{
    public function __construct(public string $game, public string $code)
    {
    }
}
