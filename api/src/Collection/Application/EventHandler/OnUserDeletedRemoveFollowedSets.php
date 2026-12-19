<?php

declare(strict_types=1);

namespace App\Collection\Application\EventHandler;

use App\Collection\Domain\Port\FollowedSetRepository;
use App\Identity\Domain\Event\UserDeleted;
use App\Shared\Application\EventHandler;

/**
 * A deleted account follows nothing any more. Idempotent, so a redelivery of the (asynchronous) event is harmless.
 */
final readonly class OnUserDeletedRemoveFollowedSets implements EventHandler
{
    public function __construct(private FollowedSetRepository $followed)
    {
    }

    public function __invoke(UserDeleted $event): void
    {
        $this->followed->removeAllForUser($event->userId->toString());
    }
}
