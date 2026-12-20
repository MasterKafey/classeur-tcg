<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Collection\Domain\Holding;
use App\Collection\Domain\Port\HoldingRepository;
use App\Shared\Application\QueryHandler;

final readonly class GetSetHoldingsHandler implements QueryHandler
{
    public function __construct(private HoldingRepository $holdings)
    {
    }

    /**
     * @return list<HoldingView> by printing then language
     */
    public function __invoke(GetSetHoldings $query): array
    {
        return array_map(
            static fn (Holding $holding): HoldingView => new HoldingView($holding->printingId(), $holding->language()->value, $holding->quantity()),
            $this->holdings->ofSet($query->userId, strtolower($query->setId)),
        );
    }
}
