<?php

declare(strict_types=1);

namespace App\Pricing\Application\Exception;

/**
 * A Cardmarket file could not be obtained: unreachable, status other than 200, too large, too slow, truncated or
 * unreadable. The previous cached file and the prices already recorded are left intact. Logged only, never
 * shown to a user (price_source_unavailable).
 */
final class PriceSourceUnavailable extends \RuntimeException
{
}
