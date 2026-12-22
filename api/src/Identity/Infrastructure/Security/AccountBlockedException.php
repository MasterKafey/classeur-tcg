<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;

final class AccountBlockedException extends CustomUserMessageAccountStatusException
{
}
