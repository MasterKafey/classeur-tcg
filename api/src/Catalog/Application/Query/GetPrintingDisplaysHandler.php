<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Application\Identifiers;
use App\Catalog\Application\Port\PrintingDisplayReader;
use App\Shared\Application\QueryHandler;

/**
 * The display data of each known printing, by printing id; unknown or malformed ids are ignored. One query.
 */
final readonly class GetPrintingDisplaysHandler implements QueryHandler
{
    public function __construct(private PrintingDisplayReader $displays)
    {
    }

    /**
     * @return array<string, PrintingDisplayView>
     */
    public function __invoke(GetPrintingDisplays $query): array
    {
        return $this->displays->displays(array_values(Identifiers::distinctPrintingIds($query->printingIds)));
    }
}
