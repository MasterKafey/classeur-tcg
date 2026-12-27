<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

/**
 * The cover of each given set (up to three printings with an image), for the other contexts (followed sets).
 */
final readonly class GetSetCovers
{
    /**
     * @param list<string> $setIds
     * @param list<string> $ownedPrintingIds printings the user holds: they come first
     */
    public function __construct(public array $setIds, public array $ownedPrintingIds)
    {
    }
}
