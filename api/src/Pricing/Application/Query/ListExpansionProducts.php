<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

final readonly class ListExpansionProducts
{
    public function __construct(public string $game, public int $expansionId)
    {
    }
}
