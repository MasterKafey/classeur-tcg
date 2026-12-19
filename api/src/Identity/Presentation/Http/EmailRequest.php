<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'EmailRequest', required: ['email'])]
final readonly class EmailRequest
{
    public function __construct(
        #[OA\Property(format: 'email', example: 'jean@exemple.fr')]
        public string $email,
    ) {
    }
}
