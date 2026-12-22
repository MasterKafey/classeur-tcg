<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

/**
 * Scheduled every day: synchronises again the followed sets that failed or are more than a week old.
 */
final readonly class RefreshTrackedSets
{
}
