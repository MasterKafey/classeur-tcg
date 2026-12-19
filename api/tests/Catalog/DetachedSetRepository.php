<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetStatus;
use App\Catalog\Domain\SyncError;
use App\Tests\Catalog\InMemory\InMemorySetDemandStore;
use App\Tests\Catalog\InMemory\InMemorySetRepository;

/**
 * In-memory repository that hands out copies, like a database would: a change that is not saved is lost.
 * Every save is also recorded, in order, as a copy of the set at that moment.
 */
final class DetachedSetRepository implements SetRepository
{
    private readonly InMemorySetRepository $inner;

    /** @var list<Set> */
    public array $saved = [];

    /** @var list<array{string, SyncError}> */
    public array $failedIfSyncing = [];

    /** When set, thrown by the next save() whose set has this status (then cleared). */
    public ?\Throwable $failNextSaveOf = null;

    public ?SetStatus $failNextSaveStatus = null;

    public function __construct(?InMemorySetDemandStore $demands = null)
    {
        $this->inner = new InMemorySetRepository($demands);
    }

    /** Stores a set without recording it as saved by the code under test. */
    public function seed(Set $set): void
    {
        $this->inner->save(clone $set);
    }

    public function save(Set $set): void
    {
        if (null !== $this->failNextSaveOf && $set->status() === $this->failNextSaveStatus) {
            $error = $this->failNextSaveOf;
            $this->failNextSaveOf = null;

            throw $error;
        }
        $this->saved[] = clone $set;
        $this->inner->save(clone $set);
    }

    public function get(SetId $id): Set
    {
        return clone $this->inner->get($id);
    }

    public function findByCode(GameCode $game, string $code): ?Set
    {
        $set = $this->inner->findByCode($game, $code);

        return null === $set ? null : clone $set;
    }

    public function search(GameCode $game, string $q, int $limit): array
    {
        return array_map(static fn (Set $set): Set => clone $set, $this->inner->search($game, $q, $limit));
    }

    public function transitionToQueued(SetId $id, bool $force): bool
    {
        return $this->inner->transitionToQueued($id, $force);
    }

    public function failIfSyncing(SetId $id, SyncError $error): void
    {
        $this->failedIfSyncing[] = [$id->toString(), $error];
        $this->inner->failIfSyncing($id, $error);
    }

    public function trackedSetsToRefresh(\DateTimeImmutable $before): array
    {
        return array_map(static fn (Set $set): Set => clone $set, $this->inner->trackedSetsToRefresh($before));
    }
}
