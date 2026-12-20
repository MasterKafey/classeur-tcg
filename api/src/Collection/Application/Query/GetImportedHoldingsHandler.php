<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Collection\Domain\Port\BatchRepository;
use App\Shared\Application\QueryHandler;

final readonly class GetImportedHoldingsHandler implements QueryHandler
{
    public function __construct(private BatchRepository $batches)
    {
    }

    /**
     * @return list<HoldingView> by printing then language
     */
    public function __invoke(GetImportedHoldings $query): array
    {
        $quantities = $this->batches->importedQuantities($query->userId);
        ksort($quantities);
        $views = [];
        foreach ($quantities as $key => $quantity) {
            [$printingId, $language] = explode('|', (string) $key, 2);
            $views[] = new HoldingView($printingId, $language, $quantity);
        }

        return $views;
    }
}
