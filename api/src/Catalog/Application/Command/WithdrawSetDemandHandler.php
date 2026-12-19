<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Domain\Port\SetDemandRepository;
use App\Catalog\Domain\SetId;
use App\Shared\Application\CommandHandler;

/**
 * Idempotent. The content already loaded stays; the set is just no longer refreshed for this user.
 */
final readonly class WithdrawSetDemandHandler implements CommandHandler
{
    public function __construct(private SetDemandRepository $demands)
    {
    }

    public function __invoke(WithdrawSetDemand $command): void
    {
        try {
            $setId = SetId::fromString($command->setId);
        } catch (\InvalidArgumentException) {
            return; // names no set: there is no demand to withdraw
        }

        $this->demands->remove($command->userId, $setId);
    }
}
