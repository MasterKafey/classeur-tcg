<?php

declare(strict_types=1);

namespace App\Catalog\Application\EventHandler;

use App\Catalog\Domain\Port\SetDemandRepository;
use App\Identity\Domain\Event\UserDeleted;
use App\Shared\Application\EventHandler;

/**
 * A deleted account no longer asks for any set: the sets it alone followed stop being refreshed.
 * Idempotent, so a redelivery of the (asynchronous) event is harmless.
 */
final readonly class OnUserDeletedWithdrawDemands implements EventHandler
{
    public function __construct(private SetDemandRepository $demands)
    {
    }

    public function __invoke(UserDeleted $event): void
    {
        $this->demands->removeAllForUser($event->userId->toString());
    }
}
