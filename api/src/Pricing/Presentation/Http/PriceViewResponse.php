<?php

declare(strict_types=1);

namespace App\Pricing\Presentation\Http;

use App\Pricing\Application\Query\PriceView;
use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'PriceView', required: ['date', 'avg', 'low', 'trend', 'avg1', 'avg7', 'avg30', 'reference'])]
final readonly class PriceViewResponse
{
    private function __construct(
        #[OA\Property(format: 'date', example: '2026-12-20')]
        public string $date,
        #[OA\Property(description: 'Average selling price, in euro cents.', example: 120, nullable: true)]
        public ?int $avg,
        #[OA\Property(description: 'Lowest price on sale, in euro cents.', example: 80, nullable: true)]
        public ?int $low,
        #[OA\Property(description: 'Trend price, in euro cents.', example: 150, nullable: true)]
        public ?int $trend,
        #[OA\Property(description: 'Average selling price over 1 day, in euro cents.', example: 110, nullable: true)]
        public ?int $avg1,
        #[OA\Property(description: 'Average selling price over 7 days, in euro cents.', example: 115, nullable: true)]
        public ?int $avg7,
        #[OA\Property(description: 'Average selling price over 30 days, in euro cents.', example: 130, nullable: true)]
        public ?int $avg30,
        #[OA\Property(description: 'What the printing is worth: trend, else 30-day average, else average.', example: 150, nullable: true)]
        public ?int $reference,
    ) {
    }

    public static function fromView(PriceView $view): self
    {
        return new self($view->date, $view->avg, $view->low, $view->trend, $view->avg1, $view->avg7, $view->avg30, $view->reference);
    }
}
