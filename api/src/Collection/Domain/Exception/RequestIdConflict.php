<?php

declare(strict_types=1);

namespace App\Collection\Domain\Exception;

use App\Shared\Domain\DomainException;

/**
 * The client request identifier was already used by another kind of write (a quick entry for an adjustment, or the reverse).
 */
final class RequestIdConflict extends DomainException
{
}
