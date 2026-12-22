<?php

declare(strict_types=1);

namespace App\LegacyImport\Application;

/**
 * A holding of the old site left out: no printing of Classeur has its set, number and rarity.
 */
final readonly class UnmatchedLine implements \Stringable
{
    public function __construct(
        public string $setCode,
        public string $number,
        public string $rarity,
        public int $quantity,
        public string $reason,
    ) {
    }

    #[\Override]
    public function __toString(): string
    {
        return \sprintf('%s %s %s ×%d (%s)', $this->setCode, $this->number, $this->rarity, $this->quantity, $this->reason);
    }
}
