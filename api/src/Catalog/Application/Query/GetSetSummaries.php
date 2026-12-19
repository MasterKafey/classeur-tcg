<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

/**
 * Summaries of the given sets, for the other contexts (followed sets).
 */
final readonly class GetSetSummaries
{
    /**
     * @param list<string> $setIds
     */
    public function __construct(public array $setIds)
    {
    }
}
