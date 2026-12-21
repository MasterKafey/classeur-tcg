<?php

declare(strict_types=1);

namespace App\Catalog\Application\EventHandler;

use App\Catalog\Domain\Port\NameCorrectionRepository;
use App\Identity\Domain\Event\UserDeleted;
use App\Shared\Application\EventHandler;

/**
 * A deleted account leaves no proposal behind, and the decisions it took stay without its name. A name it got
 * accepted stays on the card: that is the catalogue. Idempotent, so a redelivery is harmless.
 *
 * Alone in its handler on purpose: the repository clears the unit of work after its raw SQL.
 */
final readonly class OnUserDeletedRemoveCorrections implements EventHandler
{
    public function __construct(private NameCorrectionRepository $corrections)
    {
    }

    public function __invoke(UserDeleted $event): void
    {
        $userId = $event->userId->toString();
        $this->corrections->removeOfUser($userId);
        $this->corrections->forgetDecider($userId);
    }
}
