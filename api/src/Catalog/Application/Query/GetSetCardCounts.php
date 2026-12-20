<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

final readonly class GetSetCardCounts
{
    /**
     * @param list<string> $setIds
     */
    public function __construct(public array $setIds)
    {
    }
}
