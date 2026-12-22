<?php

declare(strict_types=1);

namespace App\Collection\Domain\Exception;

use App\Shared\Domain\DomainException;

/**
 * The catalogue knows no printing with this identifier.
 */
final class PrintingNotFound extends DomainException
{
}
