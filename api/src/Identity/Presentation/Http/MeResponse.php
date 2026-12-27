<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http;

use App\Identity\Infrastructure\Security\SecurityUser;
use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'MeResponse', required: ['id', 'email', 'displayName', 'handle', 'profilePublic', 'cardLanguage', 'roles', 'createdAt'])]
final readonly class MeResponse
{
    /**
     * @param list<string> $roles
     */
    public function __construct(
        #[OA\Property(format: 'uuid', example: '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f')]
        public string $id,
        #[OA\Property(format: 'email', example: 'jean@exemple.fr')]
        public string $email,
        #[OA\Property(example: 'Jean')]
        public string $displayName,
        #[OA\Property(description: 'Unique public name, in the profile address /u/{handle}.', pattern: '^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$', minLength: 3, maxLength: 30, example: 'jean-dupont')]
        public string $handle,
        #[OA\Property(description: 'Whether anyone may see the profile and collection.', example: false)]
        public bool $profilePublic,
        #[OA\Property(enum: ['fr', 'en', 'de', 'it', 'es', 'pt'], example: 'fr')]
        public string $cardLanguage,
        #[OA\Property(type: 'array', items: new OA\Items(type: 'string', example: 'ROLE_USER'))]
        public array $roles,
        #[OA\Property(format: 'date-time')]
        public string $createdAt,
    ) {
    }

    public static function fromSecurityUser(SecurityUser $user): self
    {
        return new self(
            $user->id(),
            $user->email(),
            $user->displayName(),
            $user->handle(),
            $user->isProfilePublic(),
            $user->cardLanguage(),
            array_values($user->getRoles()),
            $user->createdAt()->format(\DateTimeInterface::ATOM),
        );
    }
}
