<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * UUID value object. Generated identifiers are monotonic UUID v7: within one
 * process they are strictly increasing, even inside the same millisecond.
 */
abstract class Uuid implements \Stringable
{
    private const PATTERN = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/';
    private const COUNTER_MAX = 0xFFF;

    private static int $lastMillis = 0;
    private static int $counter = 0;
    private static ?Clock $clock = null;

    final protected function __construct(private readonly string $value)
    {
    }

    /**
     * Makes the generator read the time from a clock (null: the system time). Meant for tests, which freeze it;
     * the monotonic state restarts so that a frozen date in the past does not depend on earlier calls.
     */
    final public static function useClock(?Clock $clock): void
    {
        self::$clock = $clock;
        self::$lastMillis = 0;
        self::$counter = 0;
    }

    final public static function generate(): static
    {
        $millis = null === self::$clock ? (int) floor(microtime(true) * 1000) : (int) self::$clock->now()->format('Uv');

        if ($millis > self::$lastMillis) {
            self::$lastMillis = $millis;
            // Start below the maximum so that the counter has room to grow within the millisecond.
            self::$counter = random_int(0, 0x7FF);
        } elseif (self::$counter < self::COUNTER_MAX) {
            ++self::$counter;
        } else {
            // Counter exhausted, or the system clock went backwards: borrow the next millisecond.
            ++self::$lastMillis;
            self::$counter = random_int(0, 0x7FF);
        }

        $randB = random_bytes(8);
        $randB[0] = \chr((\ord($randB[0]) & 0x3F) | 0x80);

        $hex = \sprintf('%012x7%03x', self::$lastMillis, self::$counter).bin2hex($randB);

        return new static(\sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        ));
    }

    /**
     * Whether fromString() accepts the value (any case).
     */
    final public static function isValid(string $value): bool
    {
        return 1 === preg_match(self::PATTERN, strtolower($value));
    }

    final public static function fromString(string $value): static
    {
        $normalized = strtolower($value);
        if (1 !== preg_match(self::PATTERN, $normalized)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a valid UUID.', $value));
        }

        return new static($normalized);
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return static::class === $other::class && $this->value === $other->value;
    }
}
