<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

use App\Identity\Domain\CardLanguage;
use App\Identity\Domain\DisplayName;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\UserId;
use App\Shared\Application\CommandHandler;

final readonly class UpdateProfileHandler implements CommandHandler
{
    public function __construct(private UserRepository $users)
    {
    }

    public function __invoke(UpdateProfile $command): void
    {
        // Every value is validated before the user is touched: a rejected request changes nothing.
        $displayName = null === $command->displayName ? null : DisplayName::fromString($command->displayName);
        $cardLanguage = null === $command->cardLanguage ? null : CardLanguage::fromString($command->cardLanguage);

        $user = $this->users->get(UserId::fromString($command->userId));
        if (null !== $displayName) {
            $user->rename($displayName);
        }
        if (null !== $cardLanguage) {
            $user->changeCardLanguage($cardLanguage);
        }

        $this->users->save($user);
    }
}
