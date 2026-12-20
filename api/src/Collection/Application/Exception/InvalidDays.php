<?php

declare(strict_types=1);

namespace App\Collection\Application\Exception;

/**
 * The requested value history period is outside the allowed bounds (invalid_days).
 */
final class InvalidDays extends \DomainException
{
}
