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
    public function insertMissing(array $prices): int
    {
        $inserted = 0;
        foreach ($prices as $price) {
            $key = $price->printingId.'|'.$price->date->format('Y-m-d');
            if (!isset($this->prices[$key])) {
                $this->prices[$key] = $price;
                ++$inserted;
            }
        }

        return $inserted;
    }

    #[\Override]
    public function hasPriceOn(array $printingIds, \DateTimeImmutable $date): bool
    {
        $day = $date->format('Y-m-d');
        foreach ($printingIds as $printingId) {
            if (isset($this->prices[strtolower($printingId).'|'.$day])) {
                return true;
            }
        }

        return false;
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
        /** @var array<string, array<string, ?int>> $byPrinting printing => date => reference */
        $byPrinting = [];
        $days = [];
        foreach ($this->prices as $price) {
            if (!isset($quantities[$price->printingId])) {
                continue;
            }
            $date = $price->date->format('Y-m-d');
            $reference = $price->price->reference();
            $byPrinting[$price->printingId][$date] = $reference;
            if ($date >= $from && null !== $reference) {
                $days[$date] = true;
            }
        }
        ksort($days);

        $history = [];
        foreach (array_keys($days) as $day) {
            $valueCents = 0;
            foreach ($byPrinting as $printingId => $references) {
                $known = array_filter($references, static fn (string $date): bool => $date <= $day, \ARRAY_FILTER_USE_KEY);
                if ([] === $known) {
                    continue;
                }
                ksort($known);
                $valueCents += $quantities[$printingId] * (end($known) ?? 0);
            }
            $history[] = ['date' => (string) $day, 'valueCents' => $valueCents];
        }

        return $history;
    }
}
