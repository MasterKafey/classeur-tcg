<?php

declare(strict_types=1);

namespace App\Identity\Application\Query;

use App\Identity\Domain\Exception\UserNotFound;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\UserId;
use App\Shared\Application\QueryHandler;

/**
 * Null for an unknown or malformed id.
 */
final readonly class GetCardLanguageHandler implements QueryHandler
{
    public function __construct(private UserRepository $users)
    {
    }

    public function __invoke(GetCardLanguage $query): ?string
    {
        try {
            return $this->users->get(UserId::fromString($query->userId))->cardLanguage()->value;
        } catch (\InvalidArgumentException|UserNotFound) {
            return null;
        }
    }
}
