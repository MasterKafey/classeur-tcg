<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Identifiers;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

/**
 * ForceSetSync, but the content is loaded right away in this process instead of by the worker: the
 * SyncSetContent handler is called directly, never through the async bus. At the end the set is ready, or failed
 * with its code (a source failure is recorded, not thrown, as in SyncSetContent). A set that cannot be queued (it
 * vanished since it was read: the move is forced, so nothing else refuses it) is reported as not found, not ignored.
 */
final readonly class SyncSetNowHandler implements CommandHandler
{
    public function __construct(
        private SetRepository $sets,
        private Clock $clock,
        private SyncSetContentHandler $content,
    ) {
    }

    /**
     * @throws SetNotFound
     */
    public function __invoke(SyncSetNow $command): void
    {
        $set = $this->sets->get(Identifiers::setId($command->setId));

        if (!$this->sets->transitionToQueued($set->id(), true, $this->clock->now())) {
            throw new SetNotFound();
        }

        ($this->content)(new SyncSetContent($set->id()->toString()));
    }
}
