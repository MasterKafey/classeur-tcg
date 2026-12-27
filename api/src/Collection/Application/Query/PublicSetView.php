<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Catalog\Application\Query\SetDetail;

/**
 * The catalogue detail of a set and the holdings above 0 of the profile's owner in it.
 */
final readonly class PublicSetView
{
    public function __construct(
        public SetDetail $set,
        /** @var list<HoldingView> */
        public array $holdings,
    ) {
    }
}
