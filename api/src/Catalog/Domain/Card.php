<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

use App\Catalog\Domain\Exception\InvalidLocalizedNames;

final class Card
{
    private ?string $imageKey = null;

    /** When the last download of the image failed, for the daily refresh not to try a missing image every day. */
    private ?\DateTimeImmutable $imageAttemptedAt = null;

    /**
     * Names set by hand, by language: a synchronisation never replaces them. They are also in $names, which
     * always holds the name to show, so that every reader honours them.
     *
     * @var array<string, string>
     */
    private array $validatedNames = [];

    /** @var list<Printing> */
    private array $printings = [];

    /**
     * @param array<string, mixed> $attributes game-specific data
     */
    private function __construct(
        private readonly CardId $id,
        private readonly SetId $setId,
        private string $number,
        private LocalizedNames $names,
        private array $attributes,
        private string $sourceCardId,
        private ?int $cardmarketId = null,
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
        ?int $cardmarketId = null,
    ): self {
        return new self($id, $setId, $number, $names, $attributes, $sourceCardId, $cardmarketId);
    }

    /**
     * The source now lists this card under another number of the set (synchronisation): the card keeps its
     * identifier, so that what the collections hold of it follows it.
     */
    public function renumber(string $number): void
    {
        $this->number = $number;
    }

    /**
     * The names of the source (synchronisation): the validated languages keep their validated name.
     */
    public function rename(LocalizedNames $names): void
    {
        $this->names = $names->overriddenBy($this->validatedNames);
    }

    /**
     * Records $name as the name of the card in $language, kept across synchronisations, even when it already is
     * the current name (typed by hand, it wins over a later change of the source). Returns whether the name shown
     * changed; isNameValidated() tells whether there is anything left to record.
     *
     * @throws InvalidLocalizedNames for an unsupported language or a blank name
     */
    public function validateName(string $language, string $name): bool
    {
        $name = trim($name);
        if ('' === $name || !LocalizedNames::supports($language)) {
            throw new InvalidLocalizedNames();
        }

        $this->validatedNames[$language] = $name;
        if ($this->names->get($language) === $name) {
            return false;
        }
        $this->names = $this->names->with($language, $name);

        return true;
    }

    /**
     * Whether $name (trimmed) already is the validated name of $language.
     */
    public function isNameValidated(string $language, string $name): bool
    {
        return ($this->validatedNames[$language] ?? null) === trim($name);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function changeAttributes(array $attributes): void
    {
        $this->attributes = $attributes;
    }

    /**
     * The id given by the source follows it, but a source that does not know it (null) never erases a known one.
     */
    public function refreshCardmarketId(?int $cardmarketId): void
    {
        if (null !== $cardmarketId) {
            $this->cardmarketId = $cardmarketId;
        }
    }

    /** A source id may change; a source that gives none keeps the known one. */
    public function refreshSourceCardId(string $sourceCardId): void
    {
        if ('' !== $sourceCardId) {
            $this->sourceCardId = $sourceCardId;
        }
    }

    public function attachImage(string $key): void
    {
        $this->imageKey = $key;
    }

    /**
     * A download of the image failed (not found, refused...): kept so that it is not tried again right away.
     */
    public function recordImageAttempt(\DateTimeImmutable $at): void
    {
        $this->imageAttemptedAt = $at;
    }

    /**
     * Printings are never removed. Returns null when this rarity and finish already exist: the existing printing
     * then takes $cardmarketId when it is not null (see Printing::refreshCardmarketId()).
     *
     * @param ?int $cardmarketId product id on Cardmarket of this printing, when it has one apart from the card's
     */
    public function addPrinting(RarityCode $rarity, Finish $finish, ?int $cardmarketId = null): ?Printing
    {
        foreach ($this->printings as $printing) {
            if ($printing->rarity()->equals($rarity) && $printing->finish() === $finish) {
                $printing->refreshCardmarketId($cardmarketId);

                return null;
            }
        }

        return $this->printings[] = new Printing(PrintingId::generate(), $this->id, $rarity, $finish, $cardmarketId);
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
     * @return array<string, string>
     */
    public function validatedNames(): array
    {
        return $this->validatedNames;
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

    public function cardmarketId(): ?int
    {
        return $this->cardmarketId;
    }

    public function imageKey(): ?string
    {
        return $this->imageKey;
    }

    public function imageAttemptedAt(): ?\DateTimeImmutable
    {
        return $this->imageAttemptedAt;
    }

    /**
     * @return list<Printing>
     */
    public function printings(): array
    {
        return $this->printings;
    }
}
