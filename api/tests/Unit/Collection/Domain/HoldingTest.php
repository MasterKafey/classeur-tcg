<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Domain;

use App\Collection\Domain\Exception\InvalidDelta;
use App\Collection\Domain\Exception\QuantityLimitReached;
use App\Collection\Domain\Holding;
use App\Collection\Domain\HoldingId;
use App\Collection\Domain\Language;
use PHPUnit\Framework\TestCase;

final class HoldingTest extends TestCase
{
    private const USER = '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0001';
    private const PRINTING = '0199aaaa-bbbb-7ccc-8ddd-0000000000a1';
    private const CARD = '0199aaaa-bbbb-7ccc-8ddd-0000000000c1';
    private const SET = '0199aaaa-bbbb-7ccc-8ddd-000000000001';

    public function test_open_starts_at_zero_with_lower_case_identifiers(): void
    {
        $at = new \DateTimeImmutable('2026-12-20 10:00:00+00:00');

        $holding = Holding::open(strtoupper(self::USER), strtoupper(self::PRINTING), Language::French, strtoupper(self::CARD), strtoupper(self::SET), $at);

        self::assertSame(self::USER, $holding->userId());
        self::assertSame(self::PRINTING, $holding->printingId());
        self::assertSame(Language::French, $holding->language());
        self::assertSame(self::CARD, $holding->cardId());
        self::assertSame(self::SET, $holding->setId());
        self::assertSame(0, $holding->quantity());
        self::assertSame($at, $holding->updatedAt());
        self::assertSame(self::PRINTING.'|fr', $holding->key());
        self::assertSame(self::PRINTING.'|fr', Holding::keyOf(strtoupper(self::PRINTING), Language::French));
        self::assertFalse($holding->id()->equals(Holding::open(self::USER, self::PRINTING, Language::French, self::CARD, self::SET, $at)->id()));
    }

    public function test_apply_adds_and_returns_the_delta(): void
    {
        $holding = $this->holding(2);
        $at = new \DateTimeImmutable('2026-12-21 08:00:00+00:00');

        self::assertSame(3, $holding->apply(3, $at));
        self::assertSame(5, $holding->quantity());
        self::assertSame($at, $holding->updatedAt());
        self::assertSame(-1, $holding->apply(-1, $at));
        self::assertSame(4, $holding->quantity());
    }

    public function test_apply_never_goes_below_zero_and_returns_applied_delta(): void
    {
        $holding = $this->holding(2);

        self::assertSame(-2, $holding->apply(-5, new \DateTimeImmutable('2026-12-21 08:00:00+00:00')));
        self::assertSame(0, $holding->quantity());
    }

    public function test_removing_from_zero_applies_nothing_and_keeps_the_date(): void
    {
        $holding = $this->holding(0);
        $before = $holding->updatedAt();

        self::assertSame(0, $holding->apply(-3, new \DateTimeImmutable('2026-12-21 08:00:00+00:00')));
        self::assertSame(0, $holding->quantity());
        self::assertSame($before, $holding->updatedAt());
    }

    public function test_apply_up_to_99999_is_allowed(): void
    {
        $holding = $this->holding(99_998);

        self::assertSame(1, $holding->apply(1, new \DateTimeImmutable()));
        self::assertSame(99_999, $holding->quantity());
    }

    public function test_apply_over_99999_throws_quantity_limit_reached_and_changes_nothing(): void
    {
        $holding = $this->holding(99_990);
        $before = $holding->updatedAt();

        try {
            $holding->apply(10, new \DateTimeImmutable('2026-12-21 08:00:00+00:00'));
            self::fail('QuantityLimitReached expected');
        } catch (QuantityLimitReached) {
        }

        self::assertSame(99_990, $holding->quantity());
        self::assertSame($before, $holding->updatedAt());
    }

    public function test_zero_delta_is_invalid(): void
    {
        $holding = $this->holding(2);

        $this->expectException(InvalidDelta::class);

        $holding->apply(0, new \DateTimeImmutable());
    }

    public function test_a_stored_quantity_outside_0_to_99999_is_rejected(): void
    {
        foreach ([-1, 100_000] as $quantity) {
            try {
                $this->holding($quantity);
                self::fail(\sprintf('quantity %d accepted', $quantity));
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        self::assertSame(99_999, $this->holding(99_999)->quantity());
        self::assertSame(0, $this->holding(0)->quantity());
    }

    private function holding(int $quantity): Holding
    {
        return new Holding(
            HoldingId::generate(),
            self::USER,
            self::PRINTING,
            Language::English,
            self::CARD,
            self::SET,
            $quantity,
            new \DateTimeImmutable('2026-12-20 10:00:00+00:00'),
        );
    }
}
