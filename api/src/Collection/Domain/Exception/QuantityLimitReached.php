<?php

declare(strict_types=1);

namespace App\Collection\Domain\Exception;

use App\Shared\Domain\DomainException;

final class QuantityLimitReached extends DomainException
{
}
