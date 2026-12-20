<?php

declare(strict_types=1);

namespace App\Tests\Pricing\InMemory;

use App\Pricing\Domain\DailyPrice;
use App\Pricing\Domain\Port\PriceRepository;

final class InMemoryPriceRepository implements PriceRepository
{
    /** @var array<string, DailyPrice> keyed by "printingId|Y-m-d" */
    private array $prices = [];

    #[\Override]
    public function upsertMany(array $prices): void
    {
        foreach ($prices as $price) {
            $this->prices[$price->printingId.'|'.$price->date->format('Y-m-d')] = $price;
        }
    }

    #[\Override]
    public function latestFor(array $printingIds): array
    {
        $wanted = array_flip(array_map(strtolower(...), $printingIds));
        $latest = [];
        foreach ($this->prices as $price) {
            if (isset($wanted[$price->printingId]) && (!isset($latest[$price->printingId]) || $price->date > $latest[$price->printingId]->date)) {
                $latest[$price->printingId] = $price;
            }
        }

        return $latest;
    }

    #[\Override]
    public function historyOf(string $printingId, \DateTimeImmutable $since): array
    {
        $printingId = strtolower($printingId);
        $from = $since->format('Y-m-d');
        $history = array_values(array_filter(
            $this->prices,
            static fn (DailyPrice $price): bool => $price->printingId === $printingId && $price->date->format('Y-m-d') >= $from,
        ));
        usort($history, static fn (DailyPrice $a, DailyPrice $b): int => $a->date <=> $b->date);

        return $history;
    }

    #[\Override]
    public function valueHistory(array $quantities, \DateTimeImmutable $since): array
    {
        $from = $since->format('Y-m-d');
        $quantities = array_change_key_case($quantities);
        /** @var array<string, int> $perDay */
        $perDay = [];
        foreach ($this->prices as $price) {
            $date = $price->date->format('Y-m-d');
            $reference = $price->price->reference();
            if (!isset($quantities[$price->printingId]) || $date < $from || null === $reference) {
                continue;
            }
            $perDay[$date] = ($perDay[$date] ?? 0) + $quantities[$price->printingId] * $reference;
        }
        ksort($perDay);

        $history = [];
        foreach ($perDay as $date => $valueCents) {
            $history[] = ['date' => $date, 'valueCents' => $valueCents];
        }

        return $history;
    }
}
