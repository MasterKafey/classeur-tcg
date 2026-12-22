<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

/**
 * The three best cards of the user, for the home page.
 */
final readonly class GetShowcase
{
    public function __construct(public string $userId)
    {
    }
}
