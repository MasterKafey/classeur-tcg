<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

/**
 * Loads the content of a set now, in the calling process (a one-shot console job), whatever its status.
 */
final readonly class SyncSetNow
{
    public function __construct(public string $setId)
    {
    }
}
