<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

final readonly class GetValueHistory
{
    /**
     * @param array<string, int> $quantities printing identifier => quantity
     */
    public function __construct(
        public array $quantities,
        public \DateTimeImmutable $since,
    ) {
    }
}
