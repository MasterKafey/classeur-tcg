<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

/**
 * The progress of the user in each set they follow.
 */
final readonly class GetProgress
{
    public function __construct(public string $userId)
    {
    }
}
