<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Application\Query;

use App\Pricing\Application\Exception\InvalidDays;
use App\Pricing\Application\Query\GetLatestPrices;
use App\Pricing\Application\Query\GetLatestPricesHandler;
use App\Pricing\Application\Query\GetPrintingPriceHistory;
use App\Pricing\Application\Query\GetPrintingPriceHistoryHandler;
use App\Pricing\Application\Query\GetSetPrices;
use App\Pricing\Application\Query\GetSetPricesHandler;
use App\Pricing\Application\Query\GetValueHistory;
use App\Pricing\Application\Query\GetValueHistoryHandler;
use App\Pricing\Application\Query\PriceView;
use App\Pricing\Application\Query\ValuePoint;
use App\Pricing\Domain\DailyPrice;
use App\Pricing\Domain\Port\PriceRepository;
use App\Pricing\Domain\Price;
use App\Pricing\Domain\PriceMapping;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;
use App\Tests\Pricing\InMemory\InMemoryPriceMappingRepository;
use App\Tests\Pricing\InMemory\InMemoryPriceRepository;
use App\Tests\Shared\FrozenClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PriceQueriesTest extends TestCase
{
    private const SET = '0197c4e0-0000-7000-8000-00000000000a';
    private const P1 = '0197c4e0-0000-7000-8000-000000000001';
    private const P2 = '0197c4e0-0000-7000-8000-000000000002';
    private const P3 = '0197c4e0-0000-7000-8000-000000000003';

    private InMemoryPriceRepository $prices;
    private InMemoryPriceMappingRepository $mappings;

    protected function setUp(): void
    {
        $this->prices = new InMemoryPriceRepository();
        $this->mappings = new InMemoryPriceMappingRepository();
    }

    public function test_latest_prices_carry_the_computed_reference_and_skip_unpriced_printings(): void
    {
        $this->map(self::P1);
        $this->map(self::P2);
        $this->map(self::P3);
        $this->price(self::P1, '2026-12-19', new Price(100, 50, null, 90, 95, 120));
        $this->price(self::P1, '2026-12-20', new Price(110, 60, 130, 100, 105, 120));
        $this->price(self::P2, '2026-12-18', new Price(200, null, null, null, null, null));

        $views = (new GetLatestPricesHandler($this->mappings, $this->prices))(new GetLatestPrices([self::P1, self::P2, self::P3]));

        self::assertSame([self::P1, self::P2], array_keys($views));
        self::assertEquals(new PriceView('2026-12-20', 110, 60, 130, 100, 105, 120, 130), $views[self::P1]);
        self::assertSame(200, $views[self::P2]->reference);
        self::assertNull($views[self::P2]->trend);
    }

    public function test_latest_prices_accept_mixed_case_identifiers_and_are_keyed_in_lower_case(): void
    {
        $this->map(self::P1);
        $this->price(self::P1, '2026-12-20', new Price(null, null, 100, null, null, null));

        $views = (new GetLatestPricesHandler($this->mappings, $this->prices))(new GetLatestPrices([strtoupper(self::P1), self::P1]));

        self::assertSame([self::P1], array_keys($views));
        self::assertSame(100, $views[self::P1]->trend);
    }

    public function test_reference_falls_back_to_avg30_then_avg(): void
    {
        $this->map(self::P1);
        $this->price(self::P1, '2026-12-20', new Price(100, null, null, null, null, 120));

        $views = (new GetLatestPricesHandler($this->mappings, $this->prices))(new GetLatestPrices([self::P1]));

        self::assertSame(120, $views[self::P1]->reference);
    }

    public function test_latest_prices_ignore_a_priced_printing_without_mapping(): void
    {
        $this->map(self::P1);
        $this->price(self::P1, '2026-12-20', new Price(null, null, 100, null, null, null));
        $this->price(self::P2, '2026-12-20', new Price(null, null, 200, null, null, null));

        $views = (new GetLatestPricesHandler($this->mappings, $this->prices))(new GetLatestPrices([self::P1, self::P2]));

        self::assertSame([self::P1], array_keys($views), 'P2 has prices but no longer a mapping');
    }

    public function test_set_prices_cover_mapped_printings_and_date_is_the_most_recent(): void
    {
        $this->map(self::P1);
        $this->map(self::P2);
        $this->map(self::P3);
        $this->price(self::P1, '2026-12-19', new Price(100, null, 100, null, null, null));
        $this->price(self::P2, '2026-12-20', new Price(200, null, 210, null, null, null));

        $result = (new GetSetPricesHandler($this->mappings, $this->prices))(new GetSetPrices(self::SET));

        self::assertSame('2026-12-20', $result->priceDate);
        self::assertSame([self::P1, self::P2], array_keys($result->prices), 'P3 is mapped but unpriced');
        self::assertSame(210, $result->prices[self::P2]->reference);
    }

    public function test_set_prices_of_an_unpriced_set_are_empty(): void
    {
        $result = (new GetSetPricesHandler($this->mappings, $this->prices))(new GetSetPrices(self::SET));

        self::assertNull($result->priceDate);
        self::assertSame([], $result->prices);
    }

    public function test_history_is_windowed_while_latest_may_be_older_and_origin_is_given(): void
    {
        $this->map(self::P1);
        $this->price(self::P1, '2025-01-01', new Price(10, null, 10, null, null, null));
        $this->price(self::P1, '2026-12-01', new Price(20, null, 20, null, null, null));
        $this->price(self::P1, '2026-12-10', new Price(30, null, 30, null, null, null));

        $result = $this->history()(new GetPrintingPriceHistory(self::P1, 30));

        self::assertSame(['2026-12-01', '2026-12-10'], array_map(static fn (PriceView $v): string => $v->date, $result->history));
        self::assertSame('2026-12-10', $result->latest?->date);
        self::assertSame('heuristic', $result->mappingOrigin);

        $short = $this->history()(new GetPrintingPriceHistory(self::P1, 7));
        self::assertSame([], $short->history);
        self::assertSame(30, $short->latest?->reference, 'the latest price may be older than the window');
    }

    public function test_the_period_is_a_year_by_default_and_the_printing_id_is_case_insensitive(): void
    {
        $this->price(self::P1, '2025-12-21', new Price(10, null, 10, null, null, null));
        $this->price(self::P1, '2025-12-19', new Price(20, null, 20, null, null, null));
        $query = new GetPrintingPriceHistory(strtoupper(self::P1));

        $result = $this->history()($query);

        self::assertSame(365, $query->days);
        self::assertSame(['2025-12-21'], array_map(static fn (PriceView $v): string => $v->date, $result->history));
        self::assertSame(10, $result->latest?->reference);
    }

    public function test_history_of_an_unknown_printing_is_empty(): void
    {
        $result = $this->history()(new GetPrintingPriceHistory(self::P3, 365));

        self::assertNull($result->latest);
        self::assertSame([], $result->history);
        self::assertNull($result->mappingOrigin);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidDays(): iterable
    {
        yield 'below' => [6];
        yield 'above' => [731];
        yield 'zero' => [0];
        yield 'negative' => [-5];
    }

    #[DataProvider('invalidDays')]
    public function test_days_outside_the_bounds_are_refused(int $days): void
    {
        $this->expectException(InvalidDays::class);

        $this->history()(new GetPrintingPriceHistory(self::P1, $days));
    }

    public function test_days_bounds_are_accepted(): void
    {
        self::assertSame([], $this->history()(new GetPrintingPriceHistory(self::P1, 7))->history);
        self::assertSame([], $this->history()(new GetPrintingPriceHistory(self::P1, 730))->history);
    }

    public function test_value_history_sums_quantities_times_reference(): void
    {
        $this->map(self::P1);
        $this->map(self::P2);
        $this->price(self::P1, '2026-12-19', new Price(null, null, 100, null, null, null));
        $this->price(self::P2, '2026-12-19', new Price(null, null, 50, null, null, null));
        $this->price(self::P1, '2026-12-20', new Price(null, null, 110, null, null, null));

        $points = (new GetValueHistoryHandler($this->mappings, $this->prices))(new GetValueHistory([self::P1 => 2, self::P2 => 1], new \DateTimeImmutable('2026-12-01')));

        self::assertEquals([new ValuePoint('2026-12-19', 250), new ValuePoint('2026-12-20', 270)], $points, 'P2 keeps its price of the 19th');
    }

    public function test_value_history_ignores_the_printings_without_mapping(): void
    {
        $this->map(self::P1);
        $this->price(self::P1, '2026-12-19', new Price(null, null, 100, null, null, null));
        $this->price(self::P2, '2026-12-19', new Price(null, null, 50, null, null, null));
        $this->price(self::P2, '2026-12-20', new Price(null, null, 60, null, null, null));

        $points = (new GetValueHistoryHandler($this->mappings, $this->prices))(new GetValueHistory([strtoupper(self::P1) => 2, self::P2 => 1], new \DateTimeImmutable('2026-12-01')));

        self::assertEquals([new ValuePoint('2026-12-19', 200)], $points);
    }

    public function test_value_history_without_quantities_is_empty_and_asks_nothing(): void
    {
        $repository = $this->createMock(PriceRepository::class);
        $repository->expects(self::never())->method('valueHistory');

        self::assertSame([], (new GetValueHistoryHandler($this->mappings, $repository))(new GetValueHistory([], new \DateTimeImmutable('2026-12-01'))));
    }

    private function history(): GetPrintingPriceHistoryHandler
    {
        return new GetPrintingPriceHistoryHandler($this->prices, $this->mappings, new FrozenClock('2026-12-20 10:00:00'));
    }

    private function price(string $printingId, string $date, Price $price): void
    {
        $this->prices->upsertMany([new DailyPrice($printingId, new \DateTimeImmutable($date), $price)]);
    }

    private function map(string $printingId): void
    {
        $this->mappings->replaceComputed(self::SET, [
            ...$this->mappings->ofSet(self::SET),
            PriceMapping::heuristic($printingId, self::SET, 'yugioh', ProductId::fromInt(10), PriceVariant::Normal, new \DateTimeImmutable('2026-12-01')),
        ]);
    }
}
