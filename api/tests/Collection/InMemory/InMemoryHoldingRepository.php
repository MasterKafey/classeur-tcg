<?php

declare(strict_types=1);

namespace App\Tests\Collection\InMemory;

use App\Collection\Domain\Holding;
use App\Collection\Domain\Port\HoldingRepository;
use App\Collection\Domain\SetProgress;

/**
 * Keeps copies, like a database would: a holding changed after save() is unchanged here until saved again.
 */
final class InMemoryHoldingRepository implements HoldingRepository
{
    /** @var array<string, Holding> by holding identifier */
    private array $holdings = [];

    #[\Override]
    public function forUpdate(string $userId, array $keys): array
    {
        $wanted = [];
        foreach ($keys as [$printingId, $language]) {
            $wanted[Holding::keyOf($printingId, $language)] = true;
        }

        $found = [];
        foreach ($this->ofUser($userId) as $holding) {
            if (isset($wanted[$holding->key()])) {
                $found[$holding->key()] = clone $holding;
            }
        }

        return $found;
    }

    #[\Override]
    public function save(Holding ...$holdings): void
    {
        foreach ($holdings as $holding) {
            foreach ($this->ofUser($holding->userId()) as $stored) {
                if ($stored->key() === $holding->key() && !$stored->id()->equals($holding->id())) {
                    throw new \LogicException(\sprintf('The user already holds %s.', $holding->key()));
                }
            }
            $this->holdings[$holding->id()->toString()] = clone $holding;
        }
    }

    #[\Override]
    public function ofSet(string $userId, string $setId): array
    {
        $holdings = array_values(array_filter(
            $this->ofUser($userId),
            static fn (Holding $holding): bool => $holding->setId() === strtolower($setId) && $holding->quantity() > 0,
        ));
        usort($holdings, static fn (Holding $a, Holding $b): int => [$a->printingId(), $a->language()->value] <=> [$b->printingId(), $b->language()->value]);

        return array_map(static fn (Holding $holding): Holding => clone $holding, $holdings);
    }

    #[\Override]
    public function allOf(string $userId): array
    {
        $holdings = array_values(array_filter($this->ofUser($userId), static fn (Holding $holding): bool => $holding->quantity() > 0));
        usort($holdings, static fn (Holding $a, Holding $b): int => [$a->printingId(), $a->language()->value] <=> [$b->printingId(), $b->language()->value]);

        return array_map(static fn (Holding $holding): Holding => clone $holding, $holdings);
    }

    #[\Override]
    public function progress(string $userId, array $setIds): array
    {
        $progress = [];
        foreach ($setIds as $setId) {
            $copiesByCard = [];
            foreach ($this->ofSet($userId, $setId) as $holding) {
                $copiesByCard[$holding->cardId()] = ($copiesByCard[$holding->cardId()] ?? 0) + $holding->quantity();
            }
            $progress[$setId] = new SetProgress(
                $setId,
                \count($copiesByCard),
                array_sum($copiesByCard),
                array_sum(array_map(static fn (int $copies): int => $copies - 1, $copiesByCard)),
            );
        }

        return $progress;
    }

    #[\Override]
    public function ownedCardIds(string $userId, array $setIds): array
    {
        $owned = [];
        foreach ($setIds as $setId) {
            foreach ($this->ofSet($userId, $setId) as $holding) {
                $owned[strtolower($setId)][$holding->cardId()] = true;
            }
        }

        return array_map(static fn (array $cards): array => array_map(strval(...), array_keys($cards)), $owned);
    }

    #[\Override]
    public function quantitiesByPrinting(string $userId, ?string $setId): array
    {
        $quantities = [];
        foreach (null === $setId ? $this->allOf($userId) : $this->ofSet($userId, $setId) as $holding) {
            $quantities[$holding->printingId()] = [
                'setId' => $holding->setId(),
                'quantity' => ($quantities[$holding->printingId()]['quantity'] ?? 0) + $holding->quantity(),
            ];
        }
        ksort($quantities);

        return $quantities;
    }

    #[\Override]
    public function usersHolding(string $printingId): array
    {
        $users = [];
        foreach ($this->holdings as $holding) {
            if ($holding->printingId() === strtolower($printingId)) {
                $users[$holding->userId()] = true;
            }
        }
        $users = array_keys($users);
        sort($users);

        return array_map('strval', $users);
    }

    #[\Override]
    public function ofPrinting(string $userId, string $printingId): array
    {
        $found = array_values(array_filter($this->ofUser($userId), static fn (Holding $holding): bool => $holding->printingId() === strtolower($printingId)));

        return array_map(static fn (Holding $holding): Holding => clone $holding, $found);
    }

    #[\Override]
    public function delete(Holding $holding): void
    {
        unset($this->holdings[$holding->id()->toString()]);
    }

    #[\Override]
    public function deleteAllOf(string $userId): void
    {
        $this->holdings = array_filter($this->holdings, static fn (Holding $holding): bool => $holding->userId() !== strtolower($userId));
    }

    /**
     * @return list<Holding>
     */
    private function ofUser(string $userId): array
    {
        return array_values(array_filter($this->holdings, static fn (Holding $holding): bool => $holding->userId() === strtolower($userId)));
    }
}
