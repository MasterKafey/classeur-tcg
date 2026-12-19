<?php

declare(strict_types=1);

namespace App\Identity\Domain\Exception;

use App\Shared\Domain\DomainException;

final class EmailAlreadyUsed extends DomainException
{
}
