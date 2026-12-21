<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Identity\Application\Query\GetDisplayNames;
use App\Shared\Application\QueryBus;

/**
 * Answers GetDisplayNames from a fixed list of users; the ids asked are kept in $asked.
 */
final class StubDisplayNamesQueryBus implements QueryBus
{
    /** @var list<list<string>> */
    public array $asked = [];

    /**
     * @param array<string, string> $names user id => display name
     */
    public function __construct(private readonly array $names = [])
    {
    }

    public function ask(object $query): mixed
    {
        \assert($query instanceof GetDisplayNames);
        $this->asked[] = $query->userIds;

        return array_intersect_key($this->names, array_flip($query->userIds));
    }
}
