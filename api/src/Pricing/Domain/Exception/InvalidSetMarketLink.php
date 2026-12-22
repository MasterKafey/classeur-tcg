<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Exception;

use App\Shared\Domain\DomainException;

/**
 * A set link is heuristic or manual, and targets a Cardmarket expansion identifier (a positive 32-bit integer).
 */
final class InvalidSetMarketLink extends DomainException
{
}
