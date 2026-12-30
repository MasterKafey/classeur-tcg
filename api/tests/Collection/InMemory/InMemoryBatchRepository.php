<?php

declare(strict_types=1);

namespace App\Tests\Collection\InMemory;

use App\Collection\Domain\Batch;
use App\Collection\Domain\BatchId;
use App\Collection\Domain\BatchKind;
use App\Collection\Domain\Exception\BatchNotFound;
use App\Collection\Domain\Holding;
use App\Collection\Domain\Movement;
use App\Collection\Domain\Port\BatchRepository;

/**
 * Keeps copies, like a database would: a batch changed after add() is unchanged here until markUndone().
 */
final class InMemoryBatchRepository implements BatchRepository
{
    /** @var array<string, Batch> by batch identifier, in insertion order */
    private array $batches = [];

    #[\Override]
    public function add(Batch $batch): void
    {
        if (null !== $batch->clientRequestId() && null !== $this->byClientRequestId($batch->userId(), $batch->clientRequestId())) {
            throw new \LogicException(\sprintf('The user already has a batch for request %s.', $batch->clientRequestId()));
        }
        $this->batches[$batch->id()->toString()] = clone $batch;
    }

    #[\Override]
    public function get(string $userId, BatchId $id): Batch
    {
        $batch = $this->batches[$id->toString()] ?? null;
        if (null === $batch || $batch->userId() !== strtolower($userId)) {
            throw new BatchNotFound();
        }

        return clone $batch;
    }

    #[\Override]
    public function byClientRequestId(string $userId, string $clientRequestId): ?Batch
    {
        foreach ($this->ofUser($userId) as $batch) {
            if ($batch->clientRequestId() === strtolower($clientRequestId)) {
                return clone $batch;
            }
        }

        return null;
    }

    #[\Override]
    public function recent(string $userId, int $limit): array
    {
        $batches = $this->ofUser($userId);
        usort($batches, static fn (Batch $a, Batch $b): int => [$b->createdAt()->getTimestamp(), $b->id()->toString()] <=> [$a->createdAt()->getTimestamp(), $a->id()->toString()]);

        return array_map(static fn (Batch $batch): Batch => clone $batch, \array_slice($batches, 0, $limit));
    }

    #[\Override]
    public function allOf(string $userId): array
    {
        $batches = $this->ofUser($userId);
        usort($batches, static fn (Batch $a, Batch $b): int => [$a->createdAt()->getTimestamp(), $a->id()->toString()] <=> [$b->createdAt()->getTimestamp(), $b->id()->toString()]);

        return array_map(static fn (Batch $batch): Batch => clone $batch, $batches);
    }

    #[\Override]
    public function importedQuantities(string $userId): array
    {
        $quantities = [];
        foreach ($this->ofUser($userId) as $batch) {
            if (BatchKind::Import !== $batch->kind()) {
                continue;
            }
            foreach ($batch->movements() as $movement) {
                $key = Holding::keyOf($movement->printingId(), $movement->language());
                $quantities[$key] = ($quantities[$key] ?? 0) + $movement->appliedDelta();
            }
        }

        return $quantities;
    }

    #[\Override]
    public function markUndone(string $userId, BatchId $id, BatchId $undo, \DateTimeImmutable $at): void
    {
        $batch = $this->batches[$id->toString()] ?? null;
        if (null === $batch || $batch->userId() !== strtolower($userId) || null !== $batch->undoneAt()) {
            throw new \LogicException(\sprintf('The batch %s of the user is unknown or already undone.', $id->toString()));
        }
        $this->batches[$id->toString()] = new Batch(
            $batch->id(),
            $batch->userId(),
            $batch->kind(),
            $batch->setId(),
            $batch->clientRequestId(),
            $batch->createdAt(),
            $batch->movements(),
            $at,
            $undo,
        );
    }

    #[\Override]
    public function usersWithMovementsOf(string $printingId): array
    {
        $users = [];
        foreach ($this->batches as $batch) {
            foreach ($batch->movements() as $movement) {
                if ($movement->printingId() === strtolower($printingId)) {
                    $users[$movement->userId()] = true;
                }
            }
        }
        $users = array_keys($users);
        sort($users);

        return array_map('strval', $users);
    }

    #[\Override]
    public function moveMovements(string $userId, string $fromPrintingId, string $toPrintingId): void
    {
        $property = new \ReflectionProperty(Batch::class, 'movements');
        foreach ($this->ofUser($userId) as $batch) {
            $stored = $this->batches[$batch->id()->toString()];
            $property->setValue($stored, array_map(
                static fn (Movement $movement): Movement => $movement->printingId() !== strtolower($fromPrintingId) ? $movement : new Movement(
                    $movement->id(), $movement->batchId(), $movement->userId(), $toPrintingId, $movement->language(),
                    $movement->requestedDelta(), $movement->appliedDelta(), $movement->at(),
                ),
                $stored->movements(),
            ));
        }
    }

    #[\Override]
    public function deleteAllOf(string $userId): void
    {
        $this->batches = array_filter($this->batches, static fn (Batch $batch): bool => $batch->userId() !== strtolower($userId));
    }

    /**
     * @return list<Batch>
     */
    private function ofUser(string $userId): array
    {
        return array_values(array_filter($this->batches, static fn (Batch $batch): bool => $batch->userId() === strtolower($userId)));
    }
}
