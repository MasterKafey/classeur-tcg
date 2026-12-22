<?php

declare(strict_types=1);

namespace App\Pricing\Domain;

use App\Pricing\Domain\Exception\InvalidProductId;

/**
 * Identifier of a Cardmarket product (idProduct).
 */
final readonly class ProductId
{
    private function __construct(private int $value)
    {
    }

    /**
     * @throws InvalidProductId when the value is 0 or negative
     */
    public static function fromInt(int $value): self
    {
        if ($value <= 0) {
            throw new InvalidProductId();
        }

        return new self($value);
    }

    public function toInt(): int
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
