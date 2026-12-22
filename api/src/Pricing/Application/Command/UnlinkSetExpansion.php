<?php

declare(strict_types=1);

namespace App\Pricing\Application\Command;

final readonly class UnlinkSetExpansion
{
    public function __construct(public string $setId)
    {
    }
}
