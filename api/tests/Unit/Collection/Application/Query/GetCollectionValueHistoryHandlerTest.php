<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application\Query;

use App\Collection\Application\Exception\InvalidDays;
use App\Collection\Application\Query\GetCollectionValueHistory;
use App\Collection\Application\Query\GetCollectionValueHistoryHandler;
use App\Collection\Domain\Holding;
use App\Collection\Domain\Language;
use App\Pricing\Application\Query\GetValueHistory;
use App\Pricing\Application\Query\ValuePoint;
use App\Tests\Collection\CollectionCatalogFixture as Catalog;
use App\Tests\Collection\InMemory\InMemoryHoldingRepository;
use App\Tests\Collection\StubPricingQueryBus;
use App\Tests\Shared\FrozenClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GetCollectionValueHistoryHandlerTest extends TestCase
{
    private const ALICE = '0190a000-0000-7000-8000-000000000001';
    private const BOB = '0190a000-0000-7000-8000-000000000002';

    private InMemoryHoldingRepository $holdings;
    private StubPricingQueryBus $pricing;

    protected function setUp(): void
    {
        $this->holdings = new InMemoryHoldingRepository();
        $this->pricing = new StubPricingQueryBus();
        $this->hold(self::ALICE, Catalog::P1_C, Language::French, Catalog::SET, 2);
        $this->hold(self::ALICE, Catalog::P1_C, Language::English, Catalog::SET, 1);
        $this->hold(self::ALICE, Catalog::P2_C, Language::French, Catalog::SET, 0);
        $this->hold(self::ALICE, Catalog::OTHER_P1_UR, Language::French, Catalog::OTHER_SET, 4);
        $this->hold(self::BOB, Catalog::P2_C, Language::French, Catalog::SET, 7);
    }

    public function test_the_points_come_from_pricing_for_the_current_quantities_since_the_period_start(): void
    {
        $points = [new ValuePoint('2026-12-19', 300), new ValuePoint('2026-12-20', 320)];
        $this->pricing->willAnswerHistory($points);

        $result = $this->handler()(new GetCollectionValueHistory(self::ALICE, 90, null));

        self::assertSame($points, $result);
        self::assertEquals(
            [new GetValueHistory([Catalog::P1_C => 3, Catalog::OTHER_P1_UR => 4], new \DateTimeImmutable('2026-12-20 12:00:00 -90 days'))],
            $this->pricing->asked,
        );
    }

    public function test_the_set_restricts_the_holdings(): void
    {
        $this->pricing->willAnswerHistory([new ValuePoint('2026-12-20', 300)]);

        $this->handler()(new GetCollectionValueHistory(self::ALICE, 30, strtoupper(Catalog::OTHER_SET)));

        self::assertEquals(
            [new GetValueHistory([Catalog::OTHER_P1_UR => 4], new \DateTimeImmutable('2026-12-20 12:00:00 -30 days'))],
            $this->pricing->asked,
        );
    }

    public function test_without_holding_the_history_is_empty_and_pricing_is_not_asked(): void
    {
        self::assertSame([], $this->handler()(new GetCollectionValueHistory('0190a000-0000-7000-8000-000000000009', 90, null)));
        self::assertSame([], $this->handler()(new GetCollectionValueHistory(self::ALICE, 90, Catalog::P1_C)));
        self::assertSame([], $this->pricing->asked);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function refusedDays(): iterable
    {
        yield 'below the minimum' => [6];
        yield 'above the maximum' => [366];
        yield 'zero' => [0];
        yield 'negative' => [-90];
    }

    #[DataProvider('refusedDays')]
    public function test_days_outside_7_to_365_are_refused(int $days): void
    {
        $this->expectException(InvalidDays::class);

        $this->handler()(new GetCollectionValueHistory(self::ALICE, $days, null));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function acceptedDays(): iterable
    {
        yield 'minimum' => [7];
        yield 'maximum' => [365];
    }

    #[DataProvider('acceptedDays')]
    public function test_the_bounds_are_accepted(int $days): void
    {
        $result = $this->handler()(new GetCollectionValueHistory(self::ALICE, $days, null));

        self::assertSame([], $result);
        self::assertCount(1, $this->pricing->asked);
    }

    private function handler(): GetCollectionValueHistoryHandler
    {
        return new GetCollectionValueHistoryHandler($this->holdings, $this->pricing, new FrozenClock('2026-12-20 12:00:00'));
    }

    private function hold(string $userId, string $printingId, Language $language, string $setId, int $quantity): void
    {
        $holding = Holding::open($userId, $printingId, $language, Catalog::CARD_1, $setId, new \DateTimeImmutable());
        if ($quantity > 0) {
            $holding->apply($quantity, new \DateTimeImmutable());
        }
        $this->holdings->save($holding);
    }
}
