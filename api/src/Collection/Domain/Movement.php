<?php

declare(strict_types=1);

namespace App\Collection\Domain;

use App\Collection\Domain\Exception\InvalidDelta;

/**
 * One line of a batch: the delta asked for one printing in one language, and the delta actually applied once
 * the quantity stopped at 0. A movement that applied nothing (removing from 0) is still recorded, for history.
 */
final readonly class Movement
{
    private string $userId;
    private string $printingId;

    /**
     * @throws InvalidDelta when the requested delta is 0, or the applied one is not between 0 and the requested one
     */
    public function __construct(
        private MovementId $id,
        private BatchId $batchId,
        string $userId,
        string $printingId,
        private Language $language,
        private int $requestedDelta,
        private int $appliedDelta,
        private \DateTimeImmutable $at,
    ) {
        if (0 === $requestedDelta || $appliedDelta < min(0, $requestedDelta) || $appliedDelta > max(0, $requestedDelta)) {
            throw new InvalidDelta();
        }
        $this->userId = strtolower($userId);
        $this->printingId = strtolower($printingId);
    }

    public function id(): MovementId
    {
        return $this->id;
    }

    public function batchId(): BatchId
    {
        return $this->batchId;
    }

    public function userId(): string
    {
        return $this->userId;
    }

    public function printingId(): string
    {
        return $this->printingId;
    }

    public function language(): Language
    {
        return $this->language;
    }

    public function requestedDelta(): int
    {
        return $this->requestedDelta;
    }

    public function appliedDelta(): int
    {
        return $this->appliedDelta;
    }

    public function at(): \DateTimeImmutable
    {
        return $this->at;
    }
}
