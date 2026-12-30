<?php

declare(strict_types=1);

namespace App\Catalog\Application\EventHandler;

use App\Catalog\Domain\Port\SetRepository;
use App\Identity\Domain\Event\UserDeleted;
use App\Shared\Application\EventHandler;

/**
 * The sets a deleted account added from Yugipedia stay in the catalogue (others follow and hold them), without the
 * account. Idempotent, so a redelivery is harmless.
 *
 * Alone in its handler on purpose: the repository clears the unit of work after its raw SQL.
 */
final readonly class OnUserDeletedForgetAddedSets implements EventHandler
{
    public function __construct(private SetRepository $sets)
    {
    }

    public function __invoke(UserDeleted $event): void
    {
        $this->sets->forgetAuthor($event->userId->toString());
    }
}
