<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Query\HoldingView;
use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'HoldingView', required: ['printingId', 'language', 'quantity'])]
final readonly class HoldingResponse
{
    private function __construct(
        #[OA\Property(format: 'uuid')]
        public string $printingId,
        #[OA\Property(enum: ['fr', 'en', 'de', 'it', 'es', 'pt'])]
        public string $language,
        #[OA\Property(minimum: 1, example: 2)]
        public int $quantity,
    ) {
    }

    public static function fromView(HoldingView $view): self
    {
        return new self($view->printingId, $view->language, $view->quantity);
    }
}
