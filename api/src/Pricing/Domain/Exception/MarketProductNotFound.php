<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Exception;

use App\Shared\Domain\DomainException;

/**
 * The Cardmarket product is not in the product list of the printing's game (pricing_product).
 */
final class MarketProductNotFound extends DomainException
{
}
