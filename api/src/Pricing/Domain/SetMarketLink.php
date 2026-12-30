<?php

declare(strict_types=1);

namespace App\Pricing\Domain;

use App\Pricing\Domain\Exception\InvalidSetMarketLink;

/**
 * The Cardmarket expansion chosen for a catalogue set, or for one of its separate editions (the versions of a
 * finish sold as an expansion of their own). A heuristic link is replaced at each computation; a manual one is
 * never touched by it.
 */
final readonly class SetMarketLink
{
    /** The largest expansion identifier: the column is a 32-bit integer. */
    public const MAX_EXPANSION_ID = 2147483647;

    private string $setId;
    private ?string $edition;

    /**
     * @param string|null $edition the finish code of a separate edition, lower-cased; null for the main group
     *
     * @throws InvalidSetMarketLink when the origin is exact, the expansion is not a positive 32-bit integer, or the
     *                              edition is empty
     */
    public function __construct(string $setId, private int $expansionId, private MappingOrigin $origin, ?string $edition = null)
    {
        if (MappingOrigin::Exact === $origin || $expansionId < 1 || $expansionId > self::MAX_EXPANSION_ID || '' === $edition) {
            throw new InvalidSetMarketLink();
        }
        $this->setId = strtolower($setId);
        $this->edition = null === $edition ? null : strtolower($edition);
    }

    public static function manual(string $setId, int $expansionId, ?string $edition = null): self
    {
        return new self($setId, $expansionId, MappingOrigin::Manual, $edition);
    }

    public static function heuristic(string $setId, int $expansionId, ?string $edition = null): self
    {
        return new self($setId, $expansionId, MappingOrigin::Heuristic, $edition);
    }

    public function setId(): string
    {
        return $this->setId;
    }

    /** The finish code of the separate edition; null for the main group. */
    public function edition(): ?string
    {
        return $this->edition;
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
