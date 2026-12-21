<?php

declare(strict_types=1);

namespace App\Identity\Application\Query;

use App\Identity\Domain\Exception\UserNotFound;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\UserId;
use App\Shared\Application\QueryHandler;

/**
 * User id => display name. Unknown or malformed ids are left out: the account is gone, or never existed.
 */
final readonly class GetDisplayNamesHandler implements QueryHandler
{
    public function __construct(private UserRepository $users)
    {
    }

    /**
     * @return array<string, string>
     */
    public function __invoke(GetDisplayNames $query): array
    {
        $names = [];
        foreach ($query->userIds as $value) {
            try {
                $user = $this->users->get(UserId::fromString($value));
            } catch (\InvalidArgumentException|UserNotFound) {
                continue;
            }
            $names[$user->id()->toString()] = $user->displayName()->toString();
        }

        return $names;
    }
}
