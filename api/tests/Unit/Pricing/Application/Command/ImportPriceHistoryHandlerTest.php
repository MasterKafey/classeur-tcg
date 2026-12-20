<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Application\Command;

use App\Pricing\Application\Command\ImportPriceHistory;
use App\Pricing\Application\Command\ImportPriceHistoryHandler;
use App\Pricing\Domain\DailyPrice;
use App\Pricing\Domain\Price;
use App\Tests\Pricing\InMemory\InMemoryPriceRepository;
use PHPUnit\Framework\TestCase;

final class ImportPriceHistoryHandlerTest extends TestCase
{
    private const SET = '0199aaaa-bbbb-7ccc-8ddd-200000000001';
    private const P1 = '0199aaaa-bbbb-7ccc-8ddd-100000000001';
    private const P2 = '0199aaaa-bbbb-7ccc-8ddd-100000000002';

    private InMemoryPriceRepository $prices;
    private ImportPriceHistoryHandler $handler;

    protected function setUp(): void
    {
        $this->prices = new InMemoryPriceRepository();
        $this->handler = new ImportPriceHistoryHandler($this->prices);
    }

    public function test_it_converts_euros_to_cents_and_keeps_nulls(): void
    {
        $result = ($this->handler)(new ImportPriceHistory([
            $this->row(self::P1, '2025-06-01', ['avg' => 1.5, 'low' => 0.1, 'trend' => 2.35, 'avg1' => null, 'avg7' => 12.0, 'avg30' => 0.0]),
            $this->row(strtoupper(self::P2), '2025-06-02', []),
        ]));

        self::assertSame(2, $result->inserted);
        self::assertSame(0, $result->skippedExisting);
        $history = $this->prices->historyOf(self::P1, new \DateTimeImmutable('2025-01-01'));
        self::assertCount(1, $history);
        self::assertSame('2025-06-01', $history[0]->date->format('Y-m-d'));
        self::assertEquals(new Price(150, 10, 235, null, 1200, 0), $history[0]->price);
        self::assertEquals(new Price(null, null, null, null, null, null), $this->prices->latestFor([self::P2])[self::P2]->price);
    }

    public function test_an_existing_price_of_the_same_day_is_kept_and_counted_skipped(): void
    {
        $this->prices->upsertMany([new DailyPrice(self::P1, new \DateTimeImmutable('2025-06-01'), new Price(null, null, 999, null, null, null))]);

        $result = ($this->handler)(new ImportPriceHistory([
            $this->row(self::P1, '2025-06-01', ['trend' => 1.0]),
            $this->row(self::P1, '2025-06-02', ['trend' => 2.0]),
        ]));
        $again = ($this->handler)(new ImportPriceHistory([$this->row(self::P1, '2025-06-02', ['trend' => 3.0])]));

        self::assertSame([1, 1], [$result->inserted, $result->skippedExisting]);
        self::assertSame([0, 1], [$again->inserted, $again->skippedExisting]);
        self::assertSame([999, 200], array_map(
            static fn (DailyPrice $price): ?int => $price->price->trend,
            $this->prices->historyOf(self::P1, new \DateTimeImmutable('2025-01-01')),
        ));
    }

    public function test_an_empty_list_inserts_nothing(): void
    {
        $result = ($this->handler)(new ImportPriceHistory([]));

        self::assertSame([0, 0], [$result->inserted, $result->skippedExisting]);
    }

    /**
     * @param array<string, float|null> $euros
     *
     * @return array{printingId: string, setId: string, game: string, date: string, avg: float|null, low: float|null, trend: float|null, avg1: float|null, avg7: float|null, avg30: float|null}
     */
    private function row(string $printingId, string $date, array $euros): array
    {
        return [
            'printingId' => $printingId,
            'setId' => self::SET,
            'game' => 'yugioh',
            'date' => $date,
            'avg' => $euros['avg'] ?? null,
            'low' => $euros['low'] ?? null,
            'trend' => $euros['trend'] ?? null,
            'avg1' => $euros['avg1'] ?? null,
            'avg7' => $euros['avg7'] ?? null,
            'avg30' => $euros['avg30'] ?? null,
        ];
    }
}
