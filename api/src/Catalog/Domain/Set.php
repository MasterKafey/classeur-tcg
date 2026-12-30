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

    private SetOrigin $origin = SetOrigin::Catalog;

    /** The region of the cards of a set added on demand (JP, EN...); null for the sets of the game's own source. */
    private ?string $region = null;

    /**
     * The code printed on the cards when the stored code differs from it: a set added on demand whose printed code
     * another set of the game already holds is stored under a code of its own (TKN4-2), printed TKN4.
     */
    private ?string $printedCode = null;

    /** The user who added a set on demand (null: added from the command line, or a set of the game's source). */
    private ?string $addedBy = null;

    private function __construct(
        private readonly SetId $id,
        private readonly GameCode $game,
        private string $code,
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

    /**
     * A set its game's source does not know, added on demand from another source ($origin), under $code (unique in
     * the game) and printed $printedCode on the cards. Its source reference is the page it was added from.
     */
    public static function addOnDemand(
        SetId $id,
        GameCode $game,
        SetOrigin $origin,
        string $code,
        string $printedCode,
        ?string $region,
        string $name,
        ?\DateTimeImmutable $releaseDate,
        int $declaredCardCount,
        string $sourceRef,
        \DateTimeImmutable $listedAt,
        ?string $addedBy = null,
    ): self {
        $set = self::list($id, $game, $code, $name, $releaseDate, $declaredCardCount, $sourceRef, $listedAt);
        $set->origin = $origin;
        $set->addedBy = $addedBy;
        $printedCode = mb_strtoupper(trim($printedCode));
        $set->printedCode = $printedCode === $set->code ? null : $printedCode;
        $set->region = null === $region || '' === trim($region) ? null : mb_strtoupper(trim($region));

        return $set;
    }

    /**
     * A set added on demand leaves its stored code to a set of the game's source claiming it (TKN3 becomes TKN3-2):
     * same set, same id (the holdings follow), same printed code.
     */
    public function moveToCode(string $code): void
    {
        if ($this->comesFromGameSource()) {
            throw new \LogicException('Only a set added on demand moves to another code.');
        }
        $printed = $this->printedCode();
        $this->code = mb_strtoupper(trim($code));
        $this->printedCode = $printed === $this->code ? null : $printed;
    }

    /**
     * The folder of the set's images under its game: its code for a set of the game's source; for a set added on
     * demand, a name of its own derived from its id ("OD-" and 9 hexadecimal digits), which never changes when the set
     * moves to another code and never meets the code of a set of the source (whose images would be taken for its own).
     */
    public function imageFolder(): string
    {
        if ($this->comesFromGameSource()) {
            return $this->code;
        }

        return 'OD-'.strtoupper(substr(hash('xxh128', $this->id->toString()), 0, 9));
    }

    public function addedBy(): ?string
    {
        return $this->addedBy;
    }

    /** The account that added the set is gone: the set stays in the catalogue. */
    public function forgetAuthor(): void
    {
        $this->addedBy = null;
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
     * Moves to queued a ready set whose content was merged by an older numbering (it must be merged again by the
     * current one, e.g. to map its French edition). Any other set is left as is.
     */
    public function markQueuedForCurrentNumbering(\DateTimeImmutable $now): bool
    {
        if (SetStatus::Ready !== $this->status || $this->hasCurrentContentNumbering()) {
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

    public function origin(): SetOrigin
    {
        return $this->origin;
    }

    /** Whether the set comes from its game's own source (listed by the daily set list). */
    public function comesFromGameSource(): bool
    {
        return SetOrigin::Catalog === $this->origin;
    }

    public function region(): ?string
    {
        return $this->region;
    }

    /** The code printed on the cards: the stored code but for a set added on demand under a code of its own. */
    public function printedCode(): string
    {
        return $this->printedCode ?? $this->code;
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

    /**
     * The other codes the set is searched by: its codes in other regions, and the code printed on its cards when it
     * is stored under a code of its own.
     *
     * @return list<string>
     */
    public function aliasCodes(): array
    {
        $codes = $this->regionalCodes->distinctCodes();
        if (null !== $this->printedCode && !\in_array($this->printedCode, $codes, true)) {
            $codes[] = $this->printedCode;
        }

        return $codes;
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
