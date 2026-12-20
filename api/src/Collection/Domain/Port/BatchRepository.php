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

    /**
     * @return list<Batch> all the user's batches, oldest first
     */
    public function allOf(string $userId): array;

    /**
     * The copies brought in by the user's import batches, summed per printing and language.
     *
     * @return array<string, int> keyed by Holding::keyOf() ("printingId|language"), in no particular order
     */
    public function importedQuantities(string $userId): array;

    /**
     * Records that the user's batch was undone by the undo batch.
     *
     * @throws \LogicException when the batch does not exist, belongs to another user or was already undone
     */
    public function markUndone(string $userId, BatchId $id, BatchId $undo, \DateTimeImmutable $at): void;

    /**
     * Removes the user's batches and their movements. Idempotent.
     */
    public function deleteAllOf(string $userId): void;
}
