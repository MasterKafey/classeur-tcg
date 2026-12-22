<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

/**
 * The copies the user brought in through import batches (the old site), per printing and language. Answers a
 * list of HoldingView: what was imported, whatever was changed by hand afterwards.
 */
final readonly class GetImportedHoldings
{
    public function __construct(public string $userId)
    {
    }
}
