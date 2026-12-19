<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

final class Card
{
    private ?string $imageKey = null;

    /** @var list<Printing> */
    private array $printings = [];

    /**
     * @param array<string, mixed> $attributes game-specific data
     */
    private function __construct(
        private readonly CardId $id,
        private readonly SetId $setId,
        private readonly string $number,
        private LocalizedNames $names,
        private array $attributes,
        private readonly string $sourceCardId,
    ) {
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function create(
        CardId $id,
        SetId $setId,
        string $number,
        LocalizedNames $names,
        array $attributes,
        string $sourceCardId,
    ): self {
        return new self($id, $setId, $number, $names, $attributes, $sourceCardId);
    }

    public function rename(LocalizedNames $names): void
    {
        $this->names = $names;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function changeAttributes(array $attributes): void
    {
        $this->attributes = $attributes;
    }

    public function attachImage(string $key): void
    {
        $this->imageKey = $key;
    }

    /**
     * Printings are never removed. Returns null when this rarity and finish already exist.
     */
    public function addPrinting(RarityCode $rarity, Finish $finish): ?Printing
    {
        foreach ($this->printings as $printing) {
            if ($printing->rarity()->equals($rarity) && $printing->finish() === $finish) {
                return null;
            }
        }

        return $this->printings[] = new Printing(PrintingId::generate(), $this->id, $rarity, $finish);
    }

    public function id(): CardId
    {
        return $this->id;
    }

    public function setId(): SetId
    {
        return $this->setId;
    }

    public function number(): string
    {
        return $this->number;
    }

    public function names(): LocalizedNames
    {
        return $this->names;
    }

    /**
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return $this->attributes;
    }

    public function sourceCardId(): string
    {
        return $this->sourceCardId;
    }

    public function imageKey(): ?string
    {
        return $this->imageKey;
    }

    /**
     * @return list<Printing>
     */
    public function printings(): array
    {
        return $this->printings;
    }
}
