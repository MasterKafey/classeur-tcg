<?php

declare(strict_types=1);

namespace App\Identity\Application\Exception;

/**
 * The password given to confirm a sensitive operation is wrong.
 */
final class InvalidCredentials extends \RuntimeException
{
}
