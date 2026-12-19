<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'ResetPasswordRequest', required: ['token', 'password'])]
final readonly class ResetPasswordRequest
{
    public function __construct(
        #[OA\Property(description: 'Token received in the password reset e-mail.')]
        public string $token,
        #[OA\Property(format: 'password', minLength: 10, maxLength: 4096)]
        public string $password,
    ) {
    }
}
