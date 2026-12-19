<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\UserId;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

final readonly class RecordLoginHandler implements CommandHandler
{
    public function __construct(
        private UserRepository $users,
        private Clock $clock,
    ) {
    }

    public function __invoke(RecordLogin $command): void
    {
        $user = $this->users->get(UserId::fromString($command->userId));
        $user->recordLogin($this->clock->now());
        $this->users->save($user);
    }
}
