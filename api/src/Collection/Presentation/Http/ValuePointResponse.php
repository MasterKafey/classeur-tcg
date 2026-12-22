<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Pricing\Application\Query\ValuePoint;
use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'ValuePoint', required: ['date', 'valueCents'])]
final readonly class ValuePointResponse
{
    private function __construct(
        #[OA\Property(format: 'date', example: '2026-12-20')]
        public string $date,
        #[OA\Property(description: 'Worth of the current holdings that day, in euro cents.', example: 125000)]
        public int $valueCents,
    ) {
    }

    public static function fromPoint(ValuePoint $point): self
    {
        return new self($point->date, $point->valueCents);
    }
}
