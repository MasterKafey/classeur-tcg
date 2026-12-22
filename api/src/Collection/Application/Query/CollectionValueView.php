<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

final readonly class CollectionValueView
{
    /**
     * @param string|null        $priceDate the most recent date among the prices used (YYYY-MM-DD), null without any price
     * @param list<SetValueView> $sets      one entry per set with copies held, by set identifier
     */
    public function __construct(
        public ?string $priceDate,
        public int $totalCents,
        public int $pricedCopies,
        public int $unpricedCopies,
        public array $sets,
    ) {
    }
}
