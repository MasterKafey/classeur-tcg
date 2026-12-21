<?php

declare(strict_types=1);

namespace App\Pricing\Domain;

/**
 * Which Cardmarket product (and which of its price fields) prices a catalogue printing. One mapping per
 * printing; several printings may share a product. The printing and set identifiers are opaque UUID strings
 * of the Catalog context.
 */
final readonly class PriceMapping
{
    private string $printingId;
    private string $setId;

    public function __construct(
        string $printingId,
        string $setId,
        private string $game,
        private ProductId $productId,
        private PriceVariant $variant,
        private MappingOrigin $origin,
        private \DateTimeImmutable $mappedAt,
    ) {
        $this->printingId = strtolower($printingId);
        $this->setId = strtolower($setId);
    }

    public static function manual(string $printingId, string $setId, string $game, ProductId $productId, PriceVariant $variant, \DateTimeImmutable $at): self
    {
        return new self($printingId, $setId, $game, $productId, $variant, MappingOrigin::Manual, $at);
    }

    public static function heuristic(string $printingId, string $setId, string $game, ProductId $productId, PriceVariant $variant, \DateTimeImmutable $at): self
    {
        return new self($printingId, $setId, $game, $productId, $variant, MappingOrigin::Heuristic, $at);
    }

    public static function exact(string $printingId, string $setId, string $game, ProductId $productId, PriceVariant $variant, \DateTimeImmutable $at): self
    {
        return new self($printingId, $setId, $game, $productId, $variant, MappingOrigin::Exact, $at);
    }

    public function printingId(): string
    {
        return $this->printingId;
    }

    public function setId(): string
    {
        return $this->setId;
    }

    public function game(): string
    {
        return $this->game;
    }

    public function productId(): ProductId
    {
        return $this->productId;
    }

    public function variant(): PriceVariant
    {
        return $this->variant;
    }

    public function origin(): MappingOrigin
    {
        return $this->origin;
    }

    public function mappedAt(): \DateTimeImmutable
    {
        return $this->mappedAt;
    }
}
