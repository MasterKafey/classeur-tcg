<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\PrintingId;
use App\Shared\Application\QueryHandler;

/**
 * In the order of the given ids, each printing once; unknown or malformed ids are ignored. One query.
 */
final readonly class GetPrintingsHandler implements QueryHandler
{
    public function __construct(private CardRepository $cards)
    {
    }

    /**
     * @return list<PrintingView>
     */
    public function __invoke(GetPrintings $query): array
    {
        $ids = [];
        foreach ($query->printingIds as $value) {
            try {
                $id = PrintingId::fromString($value);
            } catch (\InvalidArgumentException) {
                continue;
            }
            $ids[$id->toString()] = $id;
        }

        return array_map(PrintingView::fromDetails(...), $this->cards->printingDetails(array_values($ids)));
    }
}
