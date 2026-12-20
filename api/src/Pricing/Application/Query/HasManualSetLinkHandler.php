<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

use App\Pricing\Domain\Port\SetMarketLinkRepository;
use App\Shared\Application\QueryHandler;

final readonly class HasManualSetLinkHandler implements QueryHandler
{
    public function __construct(private SetMarketLinkRepository $links)
    {
    }

    public function __invoke(HasManualSetLink $query): bool
    {
        return $this->links->get($query->setId)?->isManual() ?? false;
    }
}
