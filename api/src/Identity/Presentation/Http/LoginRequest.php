<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http;

use OpenApi\Attributes as OA;

/**
 * Documentation only: the body is read by the firewall's json_login authenticator.
 */
#[OA\Schema(schema: 'LoginRequest', required: ['email', 'password'])]
final readonly class LoginRequest
{
    public function __construct(
        #[OA\Property(format: 'email', example: 'jean@exemple.fr')]
        public string $email,
        #[OA\Property(format: 'password')]
        #[\SensitiveParameter]
        public string $password,
    ) {
    }
}
