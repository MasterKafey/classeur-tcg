<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Shared\Application\CurrentUser;
use Symfony\Bundle\SecurityBundle\Security;

final readonly class SecurityCurrentUser implements CurrentUser
{
    public function __construct(private Security $security)
    {
    }

    public function id(): string
    {
        return $this->idIfAuthenticated() ?? throw new \LogicException('No authenticated user.');
    }

    public function idIfAuthenticated(): ?string
    {
        $user = $this->security->getUser();

        return $user instanceof SecurityUser ? $user->id() : null;
    }
}
