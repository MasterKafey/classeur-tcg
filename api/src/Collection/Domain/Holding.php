<?php

declare(strict_types=1);

namespace App\Collection\Domain;

use App\Collection\Domain\Exception\InvalidDelta;
use App\Collection\Domain\Exception\QuantityLimitReached;

/**
 * How many copies of one printing, in one language, a user holds. Unique per (user, printing, language).
 * A quantity only ever changes by a delta and never goes below 0; a holding that falls to 0 is kept at 0.
 * The printing, card and set are Catalog identifiers kept as opaque lower-case UUID strings: the card and the
 * set are copied from Catalog when the holding is opened (a printing never changes card or set).
 */
final class Holding
{
    public const MAX_QUANTITY = 99_999;

    private string $userId;
    private string $printingId;
    private string $cardId;
    private string $setId;

    public function __construct(
        private readonly HoldingId $id,
        string $userId,
        string $printingId,
        private readonly Language $language,
        string $cardId,
        string $setId,
        private int $quantity,
        private \DateTimeImmutable $updatedAt,
    ) {
        if ($quantity < 0 || $quantity > self::MAX_QUANTITY) {
            throw new \InvalidArgumentException(\sprintf('A holding quantity is between 0 and %d, %d given.', self::MAX_QUANTITY, $quantity));
        }
        $this->userId = strtolower($userId);
        $this->printingId = strtolower($printingId);
        $this->cardId = strtolower($cardId);
        $this->setId = strtolower($setId);
    }

    public static function open(string $userId, string $printingId, Language $language, string $cardId, string $setId, \DateTimeImmutable $at): self
    {
        return new self(HoldingId::generate(), $userId, $printingId, $language, $cardId, $setId, 0, $at);
    }

    /**
     * The key under which HoldingRepository::forUpdate() returns a holding.
     */
    public static function keyOf(string $printingId, Language $language): string
    {
        return strtolower($printingId).'|'.$language->value;
    }

    /**
     * Applies a delta, stopping at 0 when removing more than is held.
     *
     * @return int the delta actually applied (between $delta and 0)
     *
     * @throws InvalidDelta         for a delta of 0
     * @throws QuantityLimitReached when the quantity would exceed 99 999; nothing is changed
     */
    public function apply(int $delta, \DateTimeImmutable $at): int
    {
        if (0 === $delta) {
            throw new InvalidDelta();
        }
        if ($this->quantity + $delta > self::MAX_QUANTITY) {
            throw new QuantityLimitReached();
        }

        $applied = max($delta, -$this->quantity);
        if (0 !== $applied) {
            $this->quantity += $applied;
            $this->updatedAt = $at;
        }

        return $applied;
    }

    public function id(): HoldingId
    {
        return $this->id;
    }

    public function userId(): string
    {
        return $this->userId;
    }

    public function printingId(): string
    {
        return $this->printingId;
    }

    public function language(): Language
    {
        return $this->language;
    }

    public function cardId(): string
    {
        return $this->cardId;
    }

    public function setId(): string
    {
        return $this->setId;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function key(): string
    {
        return self::keyOf($this->printingId, $this->language);
    }
}
