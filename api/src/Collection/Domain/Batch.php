<?php

declare(strict_types=1);

namespace App\Collection\Domain;

use App\Collection\Domain\Exception\BatchAlreadyUndone;
use App\Collection\Domain\Exception\BatchNotUndoable;
use App\Collection\Domain\Exception\InvalidDelta;
use App\Collection\Domain\Exception\RequestIdConflict;

/**
 * The origin of a group of movements (a quick entry, an adjustment, an undo, an import). The client request
 * identifier is chosen by the interface, unique per user, and makes a replayed request return the same batch.
 * Undoing a batch is recorded on it; an undo batch and an import batch cannot be undone.
 */
final class Batch
{
    private string $userId;
    private ?string $setId;
    private ?string $clientRequestId;

    /**
     * @param list<Movement> $movements in the order they were recorded
     */
    public function __construct(
        private readonly BatchId $id,
        string $userId,
        private readonly BatchKind $kind,
        ?string $setId,
        ?string $clientRequestId,
        private readonly \DateTimeImmutable $createdAt,
        private array $movements = [],
        private ?\DateTimeImmutable $undoneAt = null,
        private ?BatchId $undoBatchId = null,
    ) {
        $this->userId = strtolower($userId);
        $this->setId = null === $setId ? null : strtolower($setId);
        $this->clientRequestId = null === $clientRequestId ? null : strtolower($clientRequestId);
    }

    public static function open(string $userId, BatchKind $kind, ?string $setId, ?string $clientRequestId, \DateTimeImmutable $at): self
    {
        return new self(BatchId::generate(), $userId, $kind, $setId, $clientRequestId, $at);
    }

    /**
     * @throws InvalidDelta when the requested delta is 0, or the applied one is not between 0 and the requested one
     */
    public function record(string $printingId, Language $language, int $requestedDelta, int $appliedDelta): Movement
    {
        $movement = new Movement(MovementId::generate(), $this->id, $this->userId, $printingId, $language, $requestedDelta, $appliedDelta, $this->createdAt);
        $this->movements[] = $movement;

        return $movement;
    }

    /**
     * @throws BatchNotUndoable   for an undo or an import batch
     * @throws BatchAlreadyUndone when the batch was already undone
     */
    public function recordUndo(BatchId $undo, \DateTimeImmutable $at): void
    {
        if (!$this->isUndoableKind()) {
            throw new BatchNotUndoable();
        }
        if (null !== $this->undoneAt) {
            throw new BatchAlreadyUndone();
        }

        $this->undoneAt = $at;
        $this->undoBatchId = $undo;
    }

    /**
     * @throws RequestIdConflict when the batch is of another kind: its client request identifier was used by another write
     */
    public function assertReplayableAs(BatchKind $kind): void
    {
        if ($this->kind !== $kind) {
            throw new RequestIdConflict();
        }
    }

    public function canBeUndone(): bool
    {
        return $this->isUndoableKind() && null === $this->undoneAt;
    }

    private function isUndoableKind(): bool
    {
        return BatchKind::Undo !== $this->kind && BatchKind::Import !== $this->kind;
    }

    public function id(): BatchId
    {
        return $this->id;
    }

    public function userId(): string
    {
        return $this->userId;
    }

    public function kind(): BatchKind
    {
        return $this->kind;
    }

    public function setId(): ?string
    {
        return $this->setId;
    }

    public function clientRequestId(): ?string
    {
        return $this->clientRequestId;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @return list<Movement>
     */
    public function movements(): array
    {
        return $this->movements;
    }

    public function undoneAt(): ?\DateTimeImmutable
    {
        return $this->undoneAt;
    }

    public function undoBatchId(): ?BatchId
    {
        return $this->undoBatchId;
    }
}
