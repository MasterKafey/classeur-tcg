<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

/**
 * The French edition of each of the sets that has one (see FrenchEditionView).
 */
final readonly class GetFrenchEditions
{
    /**
     * @param list<string> $setIds
     */
    public function __construct(public array $setIds)
    {
    }
}
