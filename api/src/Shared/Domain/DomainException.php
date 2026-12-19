<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Base class of every business-rule violation raised by a domain model.
 */
abstract class DomainException extends \DomainException
{
}
