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

    private \DateTimeImmutable $statusChangedAt;

    private RegionalCodes $regionalCodes;

    /**
     * The numbering rules the content was last merged with: CONTENT_NUMBERING once merged by the current code, 1
     * for a content merged before 2026-12-31 (Yu-Gi-Oh! numbers then dropped their European region letter: LOB-003
     * could hold Dark Magician) or never merged.
     */
    private int $contentNumbering = 1;

    /** 2: the European numbers of Yu-Gi-Oh! kept apart (2026-12-31). */
    public const CONTENT_NUMBERING = 2;

    private function __construct(
        private readonly SetId $id,
        private readonly GameCode $game,
        private readonly string $code,
        private string $name,
        private ?\DateTimeImmutable $releaseDate,
        private int $declaredCardCount,
        private string $sourceRef,
        \DateTimeImmutable $listedAt,
    ) {
        $this->statusChangedAt = $listedAt;
        $this->regionalCodes = RegionalCodes::none();
    }

    public static function list(
        SetId $id,
        GameCode $game,
        string $code,
        string $name,
        ?\DateTimeImmutable $releaseDate,
        int $declaredCardCount,
        string $sourceRef,
        \DateTimeImmutable $listedAt,
    ): self {
        return new self($id, $game, mb_strtoupper(trim($code)), $name, $releaseDate, $declaredCardCount, $sourceRef, $listedAt);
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
     * Allowed from listed or failed. Forced (an administrator), from any status: a set stuck in queued or syncing
     * must be recoverable, and a duplicate run is harmless (merges are serialised per set). Returns whether it changed.
     */
    public function markQueued(\DateTimeImmutable $now, bool $force = false): bool
    {
        if (!$force && !\in_array($this->status, [SetStatus::Listed, SetStatus::Failed], true)) {
            return false;
        }

        $this->changeStatus(SetStatus::Queued, $now);

        return true;
    }

    /**
     * Whether the daily refresh must queue this set again: failed (an empty source only once it has been failed for
     * as long as a stale content: before $staleBefore); ready with a content synchronised before $staleBefore; or
     * queued or syncing since before $stuckBefore (its job was lost or crashed before starting). An administrator's
     * forced synchronisation ignores these delays.
     */
    public function isDueForRefresh(\DateTimeImmutable $staleBefore, \DateTimeImmutable $stuckBefore): bool
    {
        return match ($this->status) {
            SetStatus::Failed => SyncError::SourceEmpty !== $this->syncError || $this->statusChangedAt < $staleBefore,
            SetStatus::Ready => null !== $this->contentSyncedAt && $this->contentSyncedAt < $staleBefore,
            SetStatus::Queued, SetStatus::Syncing => $this->statusChangedAt < $stuckBefore,
            SetStatus::Listed => false,
        };
    }

    /**
     * Queues the set when it is due for a refresh (see isDueForRefresh()); the repository does the same atomically.
     * Returns whether it changed.
     */
    public function markQueuedIfDue(\DateTimeImmutable $staleBefore, \DateTimeImmutable $stuckBefore, \DateTimeImmutable $now): bool
    {
        if (!$this->isDueForRefresh($staleBefore, $stuckBefore)) {
            return false;
        }

        $this->changeStatus(SetStatus::Queued, $now);

        return true;
    }

    /**
     * Allowed from any state: a redelivered or forced job may start again.
     */
    public function markSyncing(\DateTimeImmutable $now): void
    {
        $this->changeStatus(SetStatus::Syncing, $now);
    }

    /**
     * @throws InvalidSetTransition unless syncing
     */
    public function markReady(\DateTimeImmutable $now): void
    {
        $this->assertSyncing();
        $this->changeStatus(SetStatus::Ready, $now);
        $this->contentSyncedAt = $now;
        $this->contentNumbering = self::CONTENT_NUMBERING;
        $this->syncError = null;
    }

    /**
     * @throws InvalidSetTransition unless syncing
     */
    public function markFailed(SyncError $error, \DateTimeImmutable $now): void
    {
        $this->assertSyncing();
        $this->changeStatus(SetStatus::Failed, $now);
        $this->syncError = $error;
    }

    /**
     * Replaces the codes of the set in other regions; those equal to its own code are dropped (they tell nothing).
     * Returns whether they changed.
     */
    public function changeRegionalCodes(RegionalCodes $codes): bool
    {
        $codes = $codes->without($this->code);
        if ($codes->equals($this->regionalCodes)) {
            return false;
        }

        $this->regionalCodes = $codes;

        return true;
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

    /**
     * When the status last changed (or when the set was listed): tells a set stuck in queued or syncing.
     */
    public function statusChangedAt(): \DateTimeImmutable
    {
        return $this->statusChangedAt;
    }

    public function syncError(): ?SyncError
    {
        return $this->syncError;
    }

    /** Whether the stored numbers follow the current numbering rules (what the regional numberings point at). */
    public function hasCurrentContentNumbering(): bool
    {
        return self::CONTENT_NUMBERING === $this->contentNumbering;
    }

    public function regionalCodes(): RegionalCodes
    {
        return $this->regionalCodes;
    }

    public function enabledByAdmin(): bool
    {
        return $this->enabledByAdmin;
    }

    private function changeStatus(SetStatus $status, \DateTimeImmutable $now): void
    {
        $this->status = $status;
        $this->statusChangedAt = $now;
    }

    private function assertSyncing(): void
    {
        if (SetStatus::Syncing !== $this->status) {
            throw new InvalidSetTransition();
        }
    }
}
