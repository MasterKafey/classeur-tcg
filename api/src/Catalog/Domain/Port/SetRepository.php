<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetOrigin;
use App\Catalog\Domain\SyncError;

interface SetRepository
{
    public function save(Set $set): void;

    /**
     * Inserts a new set unless its (game, code) is already there, whoever inserted it: of two concurrent
     * synchronisations of the list, one inserts and the other gets false, no exception. Returns whether it inserted.
     * The set is not managed afterwards: read it again with findByCode() to work on it.
     */
    public function add(Set $set): bool;

    /**
     * @throws SetNotFound
     */
    public function get(SetId $id): Set;

    public function findByCode(GameCode $game, string $code): ?Set;

    /**
     * Every set of the game, by code.
     *
     * @return list<Set>
     */
    public function ofGame(GameCode $game): array;

    /**
     * The set of the game whose source reference is exactly $sourceRef; null when there is none, or when several
     * sets share it (a reference is not unique for every source).
     */
    public function findBySourceRef(GameCode $game, string $sourceRef): ?Set;

    /**
     * The set of the game added from $origin whose source reference is exactly $sourceRef (unique for an origin
     * other than the game's own source: the page a set was added from); null when there is none.
     */
    public function findByOriginRef(GameCode $game, SetOrigin $origin, string $sourceRef): ?Set;

    /**
     * The sets $userId added on demand, by game then code.
     *
     * @return list<Set>
     */
    public function addedBy(string $userId): array;

    /** The sets $userId added stay in the catalogue without their author (account deleted). Idempotent. */
    public function forgetAuthor(string $userId): void;

    /**
     * With fewer than 2 characters, the sets of the game, newest release first. Otherwise those matching $q by code,
     * printed code, regional code or name, ignoring case, accents, punctuation, the leading zeros of codes and the order of the words.
     *
     * @return list<Set> at most $limit sets, best matches first, after skipping the $offset first ones
     */
    public function search(GameCode $game, string $q, int $limit, int $offset = 0): array;

    /**
     * The sets of a game for the administration, newest release first (undated last), then by code, with the number
     * of people following each. Without a query ($q blank): only the followed sets (a demand exists) and those
     * enabled by an administrator. With one: every set whose code or name contains it, ignoring case, whatever its
     * status ($q is plain text: no wildcard).
     *
     * @return list<array{set: Set, followers: int}> at most $limit rows
     */
    public function adminList(GameCode $game, string $q, int $limit): array;

    /**
     * The known sets among $ids, in the order of $ids, each once; unknown ids are ignored. One query.
     *
     * @param list<SetId> $ids
     *
     * @return list<Set>
     */
    public function ofIds(array $ids): array;

    /**
     * Atomic conditional move to queued: from listed or failed; from any status when $force (an administrator:
     * a set stuck in queued or syncing can be recovered, and a duplicate run is harmless since merges are
     * serialised per set). Records $now as the status change. Returns true only for the caller that actually
     * changed the status, so that concurrent callers queue a single synchronisation.
     */
    public function transitionToQueued(SetId $id, bool $force, \DateTimeImmutable $now): bool;

    /**
     * Atomic conditional move to queued of a set due for a refresh (Set::isDueForRefresh()): failed (an empty source
     * only once its failure is older than $staleBefore); ready with
     * a content synchronised before $staleBefore; queued or syncing since before $stuckBefore. Records $now, so
     * that of two concurrent callers only one wins.
     */
    public function requeueIfDue(SetId $id, \DateTimeImmutable $staleBefore, \DateTimeImmutable $stuckBefore, \DateTimeImmutable $now): bool;

    /**
     * Atomic conditional move to queued of a ready set whose content was merged by an older numbering
     * (Set::markQueuedForCurrentNumbering()). Records $now; of two concurrent callers only one gets true.
     */
    public function requeueForCurrentNumbering(SetId $id, \DateTimeImmutable $now): bool;

    /**
     * Atomic conditional move from syncing to failed, written without the unit of work: used after an
     * unexpected error, when the objects in memory can no longer be trusted. No-op in any other status.
     */
    public function failIfSyncing(SetId $id, SyncError $error, \DateTimeImmutable $now): void;

    /**
     * Followed sets (a demand exists or enabled by an admin) due for a refresh (Set::isDueForRefresh()): failed (an
     * empty source only once its failure is older than $staleBefore), ready with a content synchronised before
     * $staleBefore, or queued or syncing since before $stuckBefore.
     *
     * @return list<Set>
     */
    public function trackedSetsToRefresh(\DateTimeImmutable $staleBefore, \DateTimeImmutable $stuckBefore): array;

    /**
     * Ids of the followed sets (a demand exists or enabled by an admin) whose content is ready.
     *
     * @return list<SetId>
     */
    public function trackedReadySetIds(): array;
}
