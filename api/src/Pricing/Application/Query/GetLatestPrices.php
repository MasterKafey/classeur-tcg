<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

final readonly class GetLatestPrices
{
    /**
     * @param list<string> $printingIds
     */
    public function __construct(public array $printingIds)
    {
    }
}
