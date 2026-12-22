<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use OpenApi\Attributes as OA;

#[OA\Schema(required: ['field', 'code'])]
final readonly class Violation
{
    public function __construct(
        #[OA\Property(example: 'password')]
        public string $field,
        #[OA\Property(example: 'invalid_password')]
        public string $code,
    ) {
    }
}
