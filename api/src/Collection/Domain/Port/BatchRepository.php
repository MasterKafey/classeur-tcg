<?php

declare(strict_types=1);

namespace App\Collection\Domain\Port;

use App\Collection\Domain\Batch;
use App\Collection\Domain\BatchId;
use App\Collection\Domain\Exception\BatchNotFound;

interface BatchRepository
{
    /**
     * Stores a new batch with its movements.
     *
     * @throws \LogicException when the user already has a batch with the same client request identifier
     */
    public function add(Batch $batch): void;

    /**
     * @throws BatchNotFound when the batch does not exist or belongs to another user
     */
    public function get(string $userId, BatchId $id): Batch;

    public function byClientRequestId(string $userId, string $clientRequestId): ?Batch;

    /**
     * @return list<Batch> the user's latest batches, newest first
     */
    public function recent(string $userId, int $limit): array;

    public function markUndone(BatchId $id, BatchId $undo, \DateTimeImmutable $at): void;

    /**
     * Removes the user's batches and their movements. Idempotent.
     */
    public function deleteAllOf(string $userId): void;
}
