<?php

declare(strict_types=1);

namespace App\Pricing\Domain;

use App\Pricing\Domain\Exception\InvalidSetMarketLink;

/**
 * The Cardmarket expansion chosen for a catalogue set. A heuristic link is replaced at each computation;
 * a manual one is never touched by it.
 */
final readonly class SetMarketLink
{
    /** The largest expansion identifier: the column is a 32-bit integer. */
    public const MAX_EXPANSION_ID = 2147483647;

    private string $setId;

    /**
     * @throws InvalidSetMarketLink when the origin is exact, or the expansion is not a positive 32-bit integer
     */
    public function __construct(string $setId, private int $expansionId, private MappingOrigin $origin)
    {
        if (MappingOrigin::Exact === $origin || $expansionId < 1 || $expansionId > self::MAX_EXPANSION_ID) {
            throw new InvalidSetMarketLink();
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
