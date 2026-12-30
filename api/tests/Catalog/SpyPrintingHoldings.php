<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Application\Port\PrintingHoldings;

final class SpyPrintingHoldings implements PrintingHoldings
{
    /** @var list<array{from: string, to: string, card: string}> */
    public array $transfers = [];

    #[\Override]
    public function transfer(string $fromPrintingId, string $toPrintingId, string $toCardId): void
    {
        $this->transfers[] = ['from' => $fromPrintingId, 'to' => $toPrintingId, 'card' => $toCardId];
    }
}
