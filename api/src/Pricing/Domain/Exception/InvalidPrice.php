<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Exception;

use App\Shared\Domain\DomainException;

/**
 * A price amount is a number of euro cents, never negative.
 */
final class InvalidPrice extends DomainException
{
}
