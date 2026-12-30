<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetOrigin;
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

    /** @var list<list<SetId>> */
    public array $ofIdsCalls = [];

    public int $gets = 0;

    /** When set, thrown by the next save() whose set has this status (then cleared). */
    public ?\Throwable $failNextSaveOf = null;

    public ?SetStatus $failNextSaveStatus = null;

    /** Inserted behind the back of the next add(), as a concurrent run would have just done (then cleared). */
    public ?Set $insertedBeforeNextAdd = null;

    /** Makes transitionToQueued() refuse every set, as when the row vanished meanwhile. */
    public bool $refuseTransitions = false;

    /** Stored behind the back of the next requeue, as a concurrent run would have just done (then cleared). */
    public ?Set $storedBeforeNextRequeue = null;

    public function __construct(?InMemorySetDemandStore $demands = null)
    {
        $this->inner = new InMemorySetRepository($demands);
    }

    /** Stores a set without recording it as saved by the code under test. */
    public function seed(Set $set): void
    {
        $this->inner->save(clone $set);
    }

    #[\Override]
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

    #[\Override]
    public function add(Set $set): bool
    {
        if (null !== $this->insertedBeforeNextAdd) {
            $this->inner->save(clone $this->insertedBeforeNextAdd);
            $this->insertedBeforeNextAdd = null;
        }

        $inserted = $this->inner->add(clone $set);
        if ($inserted) {
            $this->saved[] = clone $set;
        }

        return $inserted;
    }

    #[\Override]
    public function get(SetId $id): Set
    {
        ++$this->gets;

        return clone $this->inner->get($id);
    }

    #[\Override]
    public function findByCode(GameCode $game, string $code): ?Set
    {
        $set = $this->inner->findByCode($game, $code);

        return null === $set ? null : clone $set;
    }

    #[\Override]
    public function ofGame(GameCode $game): array
    {
        return array_map(static fn (Set $set): Set => clone $set, $this->inner->ofGame($game));
    }

    #[\Override]
    public function findBySourceRef(GameCode $game, string $sourceRef): ?Set
    {
        $set = $this->inner->findBySourceRef($game, $sourceRef);

        return null === $set ? null : clone $set;
    }

    #[\Override]
    public function addedBy(string $userId): array
    {
        return array_map(static fn (Set $set): Set => clone $set, $this->inner->addedBy($userId));
    }

    #[\Override]
    public function forgetAuthor(string $userId): void
    {
        $this->inner->forgetAuthor($userId);
    }

    #[\Override]
    public function findByOriginRef(GameCode $game, SetOrigin $origin, string $sourceRef): ?Set
    {
        $set = $this->inner->findByOriginRef($game, $origin, $sourceRef);

        return null === $set ? null : clone $set;
    }

    #[\Override]
    public function search(GameCode $game, string $q, int $limit, int $offset = 0): array
    {
        return array_map(static fn (Set $set): Set => clone $set, $this->inner->search($game, $q, $limit, $offset));
    }

    #[\Override]
    public function adminList(GameCode $game, string $q, int $limit): array
    {
        return array_map(
            static fn (array $row): array => ['set' => clone $row['set'], 'followers' => $row['followers']],
            $this->inner->adminList($game, $q, $limit),
        );
    }

    #[\Override]
    public function ofIds(array $ids): array
    {
        $this->ofIdsCalls[] = $ids;

        return array_map(static fn (Set $set): Set => clone $set, $this->inner->ofIds($ids));
    }

    #[\Override]
    public function transitionToQueued(SetId $id, bool $force, \DateTimeImmutable $now): bool
    {
        if ($this->refuseTransitions) {
            return false;
        }
        $this->storeConcurrentChange();

        return $this->inner->transitionToQueued($id, $force, $now);
    }

    #[\Override]
    public function requeueIfDue(SetId $id, \DateTimeImmutable $staleBefore, \DateTimeImmutable $stuckBefore, \DateTimeImmutable $now): bool
    {
        return $this->inner->requeueIfDue($id, $staleBefore, $stuckBefore, $now);
    }

    #[\Override]
    public function requeueForCurrentNumbering(SetId $id, \DateTimeImmutable $now): bool
    {
        if ($this->refuseTransitions) {
            return false;
        }

        $this->storeConcurrentChange();

        return $this->inner->requeueForCurrentNumbering($id, $now);
    }

    private function storeConcurrentChange(): void
    {
        if (null !== $this->storedBeforeNextRequeue) {
            $this->inner->save(clone $this->storedBeforeNextRequeue);
            $this->storedBeforeNextRequeue = null;
        }
    }

    #[\Override]
    public function failIfSyncing(SetId $id, SyncError $error, \DateTimeImmutable $now): void
    {
        $this->failedIfSyncing[] = [$id->toString(), $error];
        $this->inner->failIfSyncing($id, $error, $now);
    }

    #[\Override]
    public function trackedSetsToRefresh(\DateTimeImmutable $staleBefore, \DateTimeImmutable $stuckBefore): array
    {
        return array_map(static fn (Set $set): Set => clone $set, $this->inner->trackedSetsToRefresh($staleBefore, $stuckBefore));
    }

    #[\Override]
    public function trackedReadySetIds(): array
    {
        return $this->inner->trackedReadySetIds();
    }
}
