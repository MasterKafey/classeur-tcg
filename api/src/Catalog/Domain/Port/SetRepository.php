<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SyncError;

interface SetRepository
{
    public function save(Set $set): void;

    /**
     * @throws SetNotFound
     */
    public function get(SetId $id): Set;

    public function findByCode(GameCode $game, string $code): ?Set;

    /**
     * @return list<Set> at most $limit sets, best matches first
     */
    public function search(GameCode $game, string $q, int $limit): array;

    /**
     * Atomic conditional move to queued: from listed or failed (and ready too when $force).
     * Returns true only for the caller that actually changed the status, so that
     * concurrent callers queue a single synchronisation.
     */
    public function transitionToQueued(SetId $id, bool $force): bool;

    /**
     * Atomic conditional move from syncing to failed, written without the unit of work: used after an
     * unexpected error, when the objects in memory can no longer be trusted. No-op in any other status.
     */
    public function failIfSyncing(SetId $id, SyncError $error): void;

    /**
     * Followed sets (a demand exists or enabled by an admin) that are failed, or ready
     * with a content synchronised before $before.
     *
     * @return list<Set>
     */
    public function trackedSetsToRefresh(\DateTimeImmutable $before): array;
}
