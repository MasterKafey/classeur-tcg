<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Event;

use App\Shared\Domain\DomainEvent;

/**
 * Integration event: the content of a set has just been synchronised and the set is ready. Plain strings, so that
 * the other contexts depend on no Catalog type.
 */
final readonly class SetContentSynced implements DomainEvent
{
    public function __construct(
        public string $setId,
        public string $game,
        private \DateTimeImmutable $at,
    ) {
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->at;
    }
}
