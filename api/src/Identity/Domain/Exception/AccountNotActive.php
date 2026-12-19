<?php

declare(strict_types=1);

namespace App\Identity\Domain\Exception;

use App\Shared\Domain\DomainException;

/**
 * Only an active account (e-mail confirmed, not blocked) can become an administrator.
 */
final class AccountNotActive extends DomainException
{
}
