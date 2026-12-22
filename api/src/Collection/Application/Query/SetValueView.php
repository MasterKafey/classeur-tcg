<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

final readonly class SetValueView
{
    public function __construct(
        public string $setId,
        public int $valueCents,
        public int $pricedCopies,
        public int $unpricedCopies,
    ) {
    }
}
