<?php

declare(strict_types=1);

namespace App\Identity\Application\Query;

/**
 * The user registered with this address, whatever its case. Answers the user's view, or null.
 */
final readonly class FindUserByEmail
{
    public function __construct(public string $email)
    {
    }
}
