<?php

declare(strict_types=1);

namespace App\Identity\Application\Query;

/**
 * The display names of the given users, for the other contexts (the author of a proposal).
 */
final readonly class GetDisplayNames
{
    /**
     * @param list<string> $userIds
     */
    public function __construct(public array $userIds)
    {
    }
}
