<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http;

use App\Identity\Application\Command\RegisterUser;
use App\Shared\Presentation\Http\RequestBody;
use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'RegisterRequest', required: ['email', 'displayName', 'password'])]
final readonly class RegisterRequest
{
    public function __construct(
        #[OA\Property(format: 'email', example: 'jean@exemple.fr')]
        public string $email,
        #[OA\Property(description: '2 to 40 characters.', example: 'Jean')]
        public string $displayName,
        #[OA\Property(format: 'password', description: '10 to 4096 characters (4096 bytes at most).')]
        #[\SensitiveParameter]
        public string $password,
        #[OA\Property(enum: ['fr', 'en', 'de', 'it', 'es', 'pt'], default: 'fr')]
        public string $cardLanguage = 'fr',
    ) {
    }

    public static function fromBody(RequestBody $body): self
    {
        return new self($body->string('email'), $body->string('displayName'), $body->string('password'), $body->string('cardLanguage', 'fr'));
    }

    public function toCommand(): RegisterUser
    {
        return new RegisterUser($this->email, $this->displayName, $this->password, $this->cardLanguage);
    }
}
