<?php

declare(strict_types=1);

namespace App\Catalog\Application\Exception;

use App\Shared\Domain\DomainException;

/** The reference names no set with a card list (any more). */
final class OnDemandSetNotFound extends DomainException
{
}
