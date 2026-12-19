<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'ConfirmEmailRequest', required: ['token'])]
final readonly class ConfirmEmailRequest
{
    public function __construct(
        #[OA\Property(description: 'Token received in the confirmation e-mail.')]
        public string $token,
    ) {
    }
}
