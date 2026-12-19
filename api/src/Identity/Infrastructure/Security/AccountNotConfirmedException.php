<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;

/**
 * A "custom message" status exception is not masked as bad credentials by the authenticator manager.
 */
final class AccountNotConfirmedException extends CustomUserMessageAccountStatusException
{
}
