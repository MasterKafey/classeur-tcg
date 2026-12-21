<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

final readonly class GetSetPricingAdmin
{
    public function __construct(public string $setId)
    {
    }
}
