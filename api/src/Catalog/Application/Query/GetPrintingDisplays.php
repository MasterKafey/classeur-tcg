<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

final readonly class GetPrintingDisplays
{
    /**
     * @param list<string> $printingIds
     */
    public function __construct(public array $printingIds)
    {
    }
}
