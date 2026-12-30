<?php

declare(strict_types=1);

namespace App\Tests\Contract\Pricing;

use App\Pricing\Domain\DailyPrice;
use App\Pricing\Domain\Port\PriceRepository;
use App\Pricing\Domain\Price;

/**
 * Behaviour every PriceRepository implementation must honour (in-memory and DBAL alike).
 */
trait PriceRepositoryContract
{
    private const P1 = '0199aaaa-bbbb-7ccc-8ddd-100000000001';
    private const P2 = '0199aaaa-bbbb-7ccc-8ddd-100000000002';
    private const P3 = '0199aaaa-bbbb-7ccc-8ddd-100000000003';

    abstract protected function prices(): PriceRepository;

    public function test_upsert_many_twice_the_same_day_keeps_the_last_value(): void
    {
        $repository = $this->prices();
        $repository->upsertMany([$this->daily(self::P1, '2026-12-20', 100)]);
        $repository->upsertMany([$this->daily(self::P1, '2026-12-20', 250), $this->daily(self::P2, '2026-12-20', 10)]);

        $latest = $repository->latestFor([self::P1, self::P2]);

        self::assertSame(250, $latest[self::P1]->price->trend);
        self::assertSame(10, $latest[self::P2]->price->trend);
        self::assertCount(1, $repository->historyOf(self::P1, new \DateTimeImmutable('2026-01-01')));
    }

    public function test_has_price_on_tells_whether_one_of_the_printings_has_a_price_that_day(): void
    {
        $repository = $this->prices();
        $repository->upsertMany([$this->daily(self::P1, '2026-12-20', 100), $this->daily(self::P2, '2026-12-19', 10)]);

        self::assertTrue($repository->hasPriceOn([self::P1, self::P3], new \DateTimeImmutable('2026-12-20 23:59:00')));
        self::assertTrue($repository->hasPriceOn([strtoupper(self::P1)], new \DateTimeImmutable('2026-12-20')));
        self::assertFalse($repository->hasPriceOn([self::P2, self::P3], new \DateTimeImmutable('2026-12-20')));
        self::assertFalse($repository->hasPriceOn([self::P1], new \DateTimeImmutable('2026-12-21')));
        self::assertFalse($repository->hasPriceOn([], new \DateTimeImmutable('2026-12-20')));
        self::assertFalse($repository->hasPriceOn(['not-a-uuid'], new \DateTimeImmutable('2026-12-20')));
    }

    public function test_insert_missing_keeps_existing_prices_and_counts_inserted_rows(): void
    {
        $repository = $this->prices();
        $repository->upsertMany([$this->daily(self::P1, '2026-12-20', 100)]);

        $inserted = $repository->insertMissing([
            $this->daily(self::P1, '2026-12-20', 999),
            $this->daily(self::P1, '2026-12-19', 90),
            $this->daily(strtoupper(self::P2), '2026-12-20', 10),
            $this->daily(self::P2, '2026-12-20', 11),
        ]);

        self::assertSame(2, $inserted);
        self::assertSame(100, $repository->latestFor([self::P1])[self::P1]->price->trend);
        self::assertSame([90, 100], array_map(
            static fn (DailyPrice $price): ?int => $price->price->trend,
            $repository->historyOf(self::P1, new \DateTimeImmutable('2026-01-01')),
        ));
        self::assertSame(10, $repository->latestFor([self::P2])[self::P2]->price->trend, 'the first price of a day wins');
        self::assertSame(0, $repository->insertMissing([$this->daily(self::P1, '2026-12-19', 1)]));
        self::assertSame(0, $repository->insertMissing([]));
    }

    public function test_every_amount_and_null_survives_a_round_trip(): void
    {
        $repository = $this->prices();
        $repository->upsertMany([
            new DailyPrice(self::P1, new \DateTimeImmutable('2026-12-20'), new Price(1, 2, 3, 4, 5, 6)),
            new DailyPrice(self::P2, new \DateTimeImmutable('2026-12-20'), new Price(null, null, null, null, null, null)),
        ]);

        $latest = $repository->latestFor([self::P1, self::P2]);

        self::assertEquals(new Price(1, 2, 3, 4, 5, 6), $latest[self::P1]->price);
        self::assertEquals(new Price(null, null, null, null, null, null), $latest[self::P2]->price);
        self::assertSame('2026-12-20', $latest[self::P1]->date->format('Y-m-d'));
        self::assertSame(self::P1, $latest[self::P1]->printingId);
    }

    public function test_latest_for_returns_the_most_recent_price_of_each_printing_and_ignores_unknown_ids(): void
    {
        $repository = $this->prices();
        $repository->upsertMany([
            $this->daily(self::P1, '2026-12-18', 100),
            $this->daily(self::P1, '2026-12-20', 300),
            $this->daily(self::P1, '2026-12-19', 200),
            $this->daily(self::P2, '2026-12-17', 50),
        ]);

        $latest = $repository->latestFor([self::P1, self::P2, self::P3]);

        self::assertEqualsCanonicalizing([self::P1, self::P2], array_keys($latest));
        self::assertSame('2026-12-20', $latest[self::P1]->date->format('Y-m-d'));
        self::assertSame(300, $latest[self::P1]->price->trend);
        self::assertSame('2026-12-17', $latest[self::P2]->date->format('Y-m-d'));
        self::assertSame([], $repository->latestFor([]));
    }

    public function test_history_of_is_ascending_and_bounded_by_since(): void
    {
        $repository = $this->prices();
        $repository->upsertMany([
            $this->daily(self::P1, '2026-12-20', 300),
            $this->daily(self::P1, '2026-12-10', 100),
            $this->daily(self::P1, '2026-12-15', 200),
            $this->daily(self::P2, '2026-12-16', 999),
        ]);

        $history = $repository->historyOf(self::P1, new \DateTimeImmutable('2026-12-15'));

        self::assertSame(['2026-12-15', '2026-12-20'], array_map(static fn (DailyPrice $price): string => $price->date->format('Y-m-d'), $history));
        self::assertSame([200, 300], array_map(static fn (DailyPrice $price): ?int => $price->price->trend, $history));
        self::assertSame([], $repository->historyOf(self::P3, new \DateTimeImmutable('2026-01-01')));
    }

    public function test_value_history_sums_quantity_times_reference_per_day(): void
    {
        $repository = $this->prices();
        $repository->upsertMany([
            $this->daily(self::P1, '2026-12-18', 100),
            $this->daily(self::P1, '2026-12-19', 110),
            $this->daily(self::P1, '2026-12-20', 120),
            $this->daily(self::P2, '2026-12-19', 1000),
            $this->daily(self::P2, '2026-12-20', 1100),
            $this->daily(self::P3, '2026-12-20', 5),
        ]);

        $history = $repository->valueHistory([self::P1 => 2, self::P2 => 1], new \DateTimeImmutable('2026-12-19'));

        self::assertSame([
            ['date' => '2026-12-19', 'valueCents' => 2 * 110 + 1000],
            ['date' => '2026-12-20', 'valueCents' => 2 * 120 + 1100],
        ], $history);
    }

    public function test_value_history_carries_the_last_known_price_forward(): void
    {
        $repository = $this->prices();
        $repository->upsertMany([
            $this->daily(self::P1, '2026-12-19', 100),
            $this->daily(self::P1, '2026-12-20', 120),
            $this->daily(self::P2, '2026-12-19', 1000),
        ]);

        $history = $repository->valueHistory([self::P1 => 2, self::P2 => 1], new \DateTimeImmutable('2026-12-01'));

        self::assertSame([
            ['date' => '2026-12-19', 'valueCents' => 2 * 100 + 1000],
            ['date' => '2026-12-20', 'valueCents' => 2 * 120 + 1000],
        ], $history, 'P2 keeps its price of the 19th on the 20th');
    }

    public function test_value_history_is_seeded_by_the_last_price_before_the_window(): void
    {
        $repository = $this->prices();
        $repository->upsertMany([
            $this->daily(self::P1, '2026-12-01', 50),
            $this->daily(self::P1, '2026-12-10', 100),
            $this->daily(self::P2, '2026-12-19', 1000),
            $this->daily(self::P2, '2026-12-20', 1100),
            $this->daily(self::P3, '2026-12-18', 7),
        ]);

        $history = $repository->valueHistory([self::P1 => 2, self::P2 => 1], new \DateTimeImmutable('2026-12-15'));

        self::assertSame([
            ['date' => '2026-12-19', 'valueCents' => 2 * 100 + 1000],
            ['date' => '2026-12-20', 'valueCents' => 2 * 100 + 1100],
        ], $history, 'days are those priced within the window, for the given printings only');
    }

    public function test_value_history_carries_the_latest_row_even_when_it_has_no_reference(): void
    {
        $repository = $this->prices();
        $repository->upsertMany([
            $this->daily(self::P1, '2026-12-19', 100),
            new DailyPrice(self::P1, new \DateTimeImmutable('2026-12-20'), new Price(null, 5, null, null, null, null)),
            $this->daily(self::P2, '2026-12-21', 1000),
        ]);

        $history = $repository->valueHistory([self::P1 => 1, self::P2 => 1], new \DateTimeImmutable('2026-12-01'));

        self::assertSame([
            ['date' => '2026-12-19', 'valueCents' => 100],
            ['date' => '2026-12-21', 'valueCents' => 1000],
        ], $history, 'the latest price of P1 has no reference from the 20th: it no longer counts, and the 20th is no point');
    }

    public function test_value_history_counts_only_priced_printings_of_a_day(): void
    {
        $repository = $this->prices();
        $repository->upsertMany([
            $this->daily(self::P1, '2026-12-19', 100),
            $this->daily(self::P1, '2026-12-20', 120),
            $this->daily(self::P2, '2026-12-20', 1100),
        ]);

        $history = $repository->valueHistory([self::P1 => 3, self::P2 => 1], new \DateTimeImmutable('2026-12-01'));

        self::assertSame([
            ['date' => '2026-12-19', 'valueCents' => 300],
            ['date' => '2026-12-20', 'valueCents' => 3 * 120 + 1100],
        ], $history);
    }

    public function test_value_history_uses_the_reference_price_and_skips_unpriced_figures(): void
    {
        $repository = $this->prices();
        $repository->upsertMany([
            new DailyPrice(self::P1, new \DateTimeImmutable('2026-12-20'), new Price(10, null, 40, null, null, 30)),
            new DailyPrice(self::P2, new \DateTimeImmutable('2026-12-20'), new Price(10, null, null, null, null, 30)),
            new DailyPrice(self::P3, new \DateTimeImmutable('2026-12-20'), new Price(10, null, null, null, null, null)),
        ]);

        $history = $repository->valueHistory([self::P1 => 1, self::P2 => 1, self::P3 => 1], new \DateTimeImmutable('2026-12-01'));

        self::assertSame([['date' => '2026-12-20', 'valueCents' => 40 + 30 + 10]], $history);
    }

    public function test_value_history_reads_a_stored_zero_as_no_data(): void
    {
        $repository = $this->prices();
        $repository->upsertMany([
            new DailyPrice(self::P1, new \DateTimeImmutable('2026-12-20'), new Price(10, null, 0, null, null, 30)),
            new DailyPrice(self::P2, new \DateTimeImmutable('2026-12-20'), new Price(0, null, 0, null, null, 0)),
        ]);

        $history = $repository->valueHistory([self::P1 => 1, self::P2 => 1], new \DateTimeImmutable('2026-12-01'));

        self::assertSame([['date' => '2026-12-20', 'valueCents' => 30]], $history);
    }

    public function test_value_history_without_quantities_is_empty(): void
    {
        self::assertSame([], $this->prices()->valueHistory([], new \DateTimeImmutable('2026-01-01')));
    }

    private function daily(string $printingId, string $date, int $trend): DailyPrice
    {
        return new DailyPrice($printingId, new \DateTimeImmutable($date), new Price(null, null, $trend, null, null, null));
    }
}
