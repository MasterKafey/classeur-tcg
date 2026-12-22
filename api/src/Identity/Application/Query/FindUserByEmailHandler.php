<?php

declare(strict_types=1);

namespace App\Identity\Application\Query;

use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\InvalidEmail;
use App\Identity\Domain\Port\UserRepository;
use App\Shared\Application\QueryHandler;

/**
 * The address is normalized like at registration (trimmed, lower case); an address that is not one finds nobody.
 */
final readonly class FindUserByEmailHandler implements QueryHandler
{
    public function __construct(private UserRepository $users)
    {
    }

    public function __invoke(FindUserByEmail $query): ?UserView
    {
        try {
            $email = Email::fromString($query->email);
        } catch (InvalidEmail) {
            return null;
        }
        $user = $this->users->findByEmail($email);

        return null === $user ? null : UserView::fromUser($user);
    }
}
