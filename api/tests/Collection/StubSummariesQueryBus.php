<?php

declare(strict_types=1);

namespace App\Tests\Collection;

use App\Catalog\Application\Query\GetSetSummaries;
use App\Catalog\Application\Query\SetSummary;
use App\Shared\Application\QueryBus;

/**
 * Answers GetSetSummaries from a fixed catalogue (known ids only, in the order asked).
 */
final readonly class StubSummariesQueryBus implements QueryBus
{
    /**
     * @param array<string, SetSummary> $summaries by set id
     */
    public function __construct(private array $summaries = [])
    {
    }

    public function ask(object $query): mixed
    {
        \assert($query instanceof GetSetSummaries);

        $found = [];
        foreach ($query->setIds as $id) {
            if (isset($this->summaries[$id])) {
                $found[] = $this->summaries[$id];
            }
        }

        return $found;
    }
}
