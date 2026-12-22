<?php

declare(strict_types=1);

namespace App\Pricing\Domain;

/**
 * The Cardmarket expansion chosen for a catalogue set. A heuristic link is replaced at each computation;
 * a manual one is never touched by it.
 */
final readonly class SetMarketLink
{
    private string $setId;

    /**
     * @throws \InvalidArgumentException when the origin is exact: a link is heuristic or manual
     */
    public function __construct(string $setId, private int $expansionId, private MappingOrigin $origin)
    {
        if (MappingOrigin::Exact === $origin) {
            throw new \InvalidArgumentException('A set link is heuristic or manual.');
        }
        $this->setId = strtolower($setId);
    }

    public static function manual(string $setId, int $expansionId): self
    {
        return new self($setId, $expansionId, MappingOrigin::Manual);
    }

    public static function heuristic(string $setId, int $expansionId): self
    {
        return new self($setId, $expansionId, MappingOrigin::Heuristic);
    }

    public function setId(): string
    {
        return $this->setId;
    }

    public function expansionId(): int
    {
        return $this->expansionId;
    }

    public function origin(): MappingOrigin
    {
        return $this->origin;
    }

    public function isManual(): bool
    {
        return MappingOrigin::Manual === $this->origin;
    }
}
