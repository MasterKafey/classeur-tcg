<?php

declare(strict_types=1);

namespace App\Pricing\Application\Command;

final readonly class UnmapPrinting
{
    public function __construct(public string $printingId)
    {
    }
}
