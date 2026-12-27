<?php

declare(strict_types=1);

namespace App\Tests\Collection;

use App\Catalog\Application\Query\GetSetCovers;
use App\Catalog\Application\Query\GetSetSummaries;
use App\Catalog\Application\Query\SetCoverView;
use App\Catalog\Application\Query\SetSummary;
use App\Shared\Application\QueryBus;

/**
 * Answers GetSetSummaries from a fixed catalogue (known ids only, in the order asked), and GetSetCovers from fixed covers.
 */
final class StubSummariesQueryBus implements QueryBus
{
    /** The last GetSetCovers received. */
    public ?GetSetCovers $coversAsked = null;

    /**
     * @param array<string, SetSummary>         $summaries by set id
     * @param array<string, list<SetCoverView>> $covers    by set id
     */
    public function __construct(private readonly array $summaries = [], private readonly array $covers = [])
    {
    }

    public function ask(object $query): mixed
    {
        if ($query instanceof GetSetCovers) {
            $this->coversAsked = $query;

            return array_intersect_key($this->covers, array_flip($query->setIds));
        }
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
