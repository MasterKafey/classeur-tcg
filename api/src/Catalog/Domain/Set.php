<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

use App\Catalog\Domain\Exception\InvalidSetTransition;

/**
 * A card set of one game. Lifecycle: listed -> queued -> syncing -> ready | failed.
 */
final class Set
{
    private SetStatus $status = SetStatus::Listed;

    private ?\DateTimeImmutable $contentSyncedAt = null;

    private ?SyncError $syncError = null;

    private bool $enabledByAdmin = false;

    private function __construct(
        private readonly SetId $id,
        private readonly GameCode $game,
        private readonly string $code,
        private string $name,
        private ?\DateTimeImmutable $releaseDate,
        private int $declaredCardCount,
        private string $sourceRef,
    ) {
    }

    public static function list(
        SetId $id,
        GameCode $game,
        string $code,
        string $name,
        ?\DateTimeImmutable $releaseDate,
        int $declaredCardCount,
        string $sourceRef,
    ): self {
        return new self($id, $game, mb_strtoupper(trim($code)), $name, $releaseDate, $declaredCardCount, $sourceRef);
    }

    public function updateListing(string $name, ?\DateTimeImmutable $releaseDate, int $declaredCardCount, string $sourceRef): void
    {
        $this->name = $name;
        $this->releaseDate = $releaseDate;
        $this->declaredCardCount = $declaredCardCount;
        $this->sourceRef = $sourceRef;
    }

    /**
     * Queues the content synchronisation; the repository does the same atomically.
     * Allowed from listed or failed, and from ready too when forced. Returns whether it changed.
     */
    public function markQueued(bool $force = false): bool
    {
        $allowed = [SetStatus::Listed, SetStatus::Failed];
        if ($force) {
            $allowed[] = SetStatus::Ready;
        }
        if (!\in_array($this->status, $allowed, true)) {
            return false;
        }

        $this->status = SetStatus::Queued;

        return true;
    }

    /**
     * Allowed from any state: a redelivered or forced job may start again.
     */
    public function markSyncing(): void
    {
        $this->status = SetStatus::Syncing;
    }

    /**
     * @throws InvalidSetTransition unless syncing
     */
    public function markReady(\DateTimeImmutable $now): void
    {
        $this->assertSyncing();
        $this->status = SetStatus::Ready;
        $this->contentSyncedAt = $now;
        $this->syncError = null;
    }

    /**
     * @throws InvalidSetTransition unless syncing
     */
    public function markFailed(SyncError $error): void
    {
        $this->assertSyncing();
        $this->status = SetStatus::Failed;
        $this->syncError = $error;
    }

    public function enable(bool $enabled): void
    {
        $this->enabledByAdmin = $enabled;
    }

    public function id(): SetId
    {
        return $this->id;
    }

    public function game(): GameCode
    {
        return $this->game;
    }

    public function code(): string
    {
        return $this->code;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function releaseDate(): ?\DateTimeImmutable
    {
        return $this->releaseDate;
    }

    public function declaredCardCount(): int
    {
        return $this->declaredCardCount;
    }

    public function sourceRef(): string
    {
        return $this->sourceRef;
    }

    public function status(): SetStatus
    {
        return $this->status;
    }

    public function contentSyncedAt(): ?\DateTimeImmutable
    {
        return $this->contentSyncedAt;
    }

    public function syncError(): ?SyncError
    {
        return $this->syncError;
    }

    public function enabledByAdmin(): bool
    {
        return $this->enabledByAdmin;
    }

    private function assertSyncing(): void
    {
        if (SetStatus::Syncing !== $this->status) {
            throw new InvalidSetTransition();
        }
    }
}
