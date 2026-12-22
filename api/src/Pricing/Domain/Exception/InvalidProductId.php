<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Exception;

use App\Shared\Domain\DomainException;

/**
 * A Cardmarket product identifier is a positive integer.
 */
final class InvalidProductId extends DomainException
{
}
