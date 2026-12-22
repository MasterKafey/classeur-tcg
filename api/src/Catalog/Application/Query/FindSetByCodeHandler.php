<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Application\Identifiers;
use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\QueryHandler;

final readonly class FindSetByCodeHandler implements QueryHandler
{
    public function __construct(private SetRepository $sets)
    {
    }

    public function __invoke(FindSetByCode $query): ?SetSummary
    {
        $set = $this->sets->findByCode(Identifiers::gameCode($query->game), $query->code);

        return null === $set ? null : SetSummary::fromSet($set);
    }
}
