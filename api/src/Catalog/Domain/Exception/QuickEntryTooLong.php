<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Exception;

use App\Shared\Domain\DomainException;

/**
 * A quick-entry text over the limits: it is refused before being read.
 */
final class QuickEntryTooLong extends DomainException
{
    public const MAX_CHARACTERS = 4000;
    public const MAX_TOKENS = 200;
}
