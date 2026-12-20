<?php

declare(strict_types=1);

namespace App\Pricing\Application\Exception;

/**
 * The requested history period is outside the allowed bounds (invalid_days).
 */
final class InvalidDays extends \DomainException
{
}
