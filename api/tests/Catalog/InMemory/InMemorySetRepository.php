<?php

declare(strict_types=1);

namespace App\Tests\Catalog\InMemory;

use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetOrigin;
use App\Catalog\Domain\SetStatus;
use App\Catalog\Domain\SyncError;
use App\Catalog\Infrastructure\Persistence\Doctrine\SearchText;

final class InMemorySetRepository implements SetRepository
{
    /** @var array<string, Set> */
    private array $sets = [];

    private readonly InMemorySetDemandStore $demands;

    /** Run once at the start of the next add() calls: a concurrent insertion, between a read and the insert. */
    public ?\Closure $beforeAdd = null;

    public function __construct(?InMemorySetDemandStore $demands = null)
    {
        $this->demands = $demands ?? new InMemorySetDemandStore();
    }

    #[\Override]
    public function save(Set $set): void
    {
        $this->sets[$set->id()->toString()] = $set;
    }

    #[\Override]
    public function add(Set $set): bool
    {
        if (null !== $this->beforeAdd) {
            ($this->beforeAdd)();
        }
        if (null !== $this->findByCode($set->game(), $set->code())) {
            return false;
        }
        // The unique reference of a set added on demand.
        if (!$set->comesFromGameSource() && null !== $this->findByOriginRef($set->game(), $set->origin(), $set->sourceRef())) {
            return false;
        }
        $this->sets[$set->id()->toString()] = $set;

        return true;
    }

    #[\Override]
    public function get(SetId $id): Set
    {
        return $this->sets[$id->toString()] ?? throw new SetNotFound();
    }

    #[\Override]
    public function findByCode(GameCode $game, string $code): ?Set
    {
        $code = mb_strtoupper(trim($code));
        foreach ($this->sets as $set) {
            if ($set->game()->equals($game) && $set->code() === $code) {
                return $set;
            }
        }

        return null;
    }

    #[\Override]
    public function ofGame(GameCode $game): array
    {
        $sets = array_values(array_filter($this->sets, static fn (Set $set): bool => $set->game()->equals($game)));
        usort($sets, static fn (Set $a, Set $b): int => strcmp($a->code(), $b->code()));

        return $sets;
    }

    #[\Override]
    public function findBySourceRef(GameCode $game, string $sourceRef): ?Set
    {
        $found = array_values(array_filter(
            $this->sets,
            static fn (Set $set): bool => $set->game()->equals($game) && $set->sourceRef() === $sourceRef,
        ));

        return 1 === \count($found) ? $found[0] : null;
    }

    #[\Override]
    public function addedBy(string $userId): array
    {
        $sets = array_values(array_filter($this->sets, static fn (Set $set): bool => $userId === $set->addedBy()));
        usort($sets, static fn (Set $a, Set $b): int => [$a->game()->toString(), $a->code()] <=> [$b->game()->toString(), $b->code()]);

        return $sets;
    }

    #[\Override]
    public function forgetAuthor(string $userId): void
    {
        foreach ($this->addedBy($userId) as $set) {
            $set->forgetAuthor();
        }
    }

    #[\Override]
    public function findByOriginRef(GameCode $game, SetOrigin $origin, string $sourceRef): ?Set
    {
        foreach ($this->sets as $set) {
            if ($set->game()->equals($game) && $origin === $set->origin() && $sourceRef === $set->sourceRef()) {
                return $set;
            }
        }

        return null;
    }

    #[\Override]
    public function search(GameCode $game, string $q, int $limit, int $offset = 0): array
    {
        $q = mb_strtolower(trim($q));
        $inGame = array_values(array_filter($this->sets, static fn (Set $set): bool => $set->game()->equals($game)));

        if (mb_strlen($q) < 2) {
            usort($inGame, $this->newestFirst(...));

            return \array_slice($inGame, max(0, $offset), max(0, $limit));
        }

        $words = array_values(array_filter(preg_split('/\s+/u', $q) ?: [], static fn (string $word): bool => '' !== SearchText::normalize($word)));
        if ([] === $words) {
            return [];
        }

        $rank = static function (Set $set) use ($q, $words): ?int {
            $code = mb_strtolower($set->code());
            $key = SearchText::codeKey($set->code());
            $name = SearchText::normalize($set->name());
            $aliases = SearchText::aliasKeys($set->aliasCodes());
            $codeStarts = str_starts_with($code, $q) || str_starts_with($key, SearchText::codeKey($q)) || str_contains($aliases, ' '.SearchText::codeKey($q));
            $everyWord = array_all($words, static fn (string $word): bool => str_contains($name, SearchText::normalize($word)) || str_contains($key, SearchText::codeKey($word)) || str_contains($aliases, SearchText::codeKey($word)));

            return match (true) {
                !$codeStarts && !$everyWord => null,
                $code === $q || str_contains($aliases, ' '.SearchText::codeKey($q).' ') => 0,
                $key === SearchText::codeKey($q) => 1,
                $codeStarts => 2,
                str_starts_with($name, SearchText::normalize($q)) => 3,
                default => 4,
            };
        };

        $ranked = [];
        foreach ($inGame as $set) {
            $position = $rank($set);
            if (null !== $position) {
                $ranked[] = [$position, $set];
            }
        }
        usort($ranked, fn (array $a, array $b): int => $a[0] <=> $b[0] ?: $this->newestFirst($a[1], $b[1]));

        return \array_slice(array_map(static fn (array $entry): Set => $entry[1], $ranked), max(0, $offset), max(0, $limit));
    }

    #[\Override]
    public function adminList(GameCode $game, string $q, int $limit): array
    {
        $q = mb_strtolower(trim($q));
        $rows = [];
        foreach ($this->sets as $set) {
            if (!$set->game()->equals($game)) {
                continue;
            }
            $followers = $this->demands->countFor($set->id()->toString());
            $matches = '' === $q
                ? $set->enabledByAdmin() || $followers > 0
                : str_contains(mb_strtolower($set->code()), $q) || str_contains(mb_strtolower($set->name()), $q);
            if ($matches) {
                $rows[] = ['set' => $set, 'followers' => $followers];
            }
        }
        usort($rows, fn (array $a, array $b): int => $this->newestFirst($a['set'], $b['set']));

        return \array_slice($rows, 0, max(0, $limit));
    }

    #[\Override]
    public function ofIds(array $ids): array
    {
        $found = [];
        foreach ($ids as $id) {
            $set = $this->sets[$id->toString()] ?? null;
            if (null !== $set) {
                $found[$id->toString()] = $set;
            }
        }

        return array_values($found);
    }

    #[\Override]
    public function transitionToQueued(SetId $id, bool $force, \DateTimeImmutable $now): bool
    {
        $set = $this->sets[$id->toString()] ?? null;

        return null !== $set && $set->markQueued($now, $force);
    }

    #[\Override]
    public function requeueIfDue(SetId $id, \DateTimeImmutable $staleBefore, \DateTimeImmutable $stuckBefore, \DateTimeImmutable $now): bool
    {
        $set = $this->sets[$id->toString()] ?? null;

        return null !== $set && $set->markQueuedIfDue($staleBefore, $stuckBefore, $now);
    }

    #[\Override]
    public function requeueForCurrentNumbering(SetId $id, \DateTimeImmutable $now): bool
    {
        $set = $this->sets[$id->toString()] ?? null;

        return null !== $set && $set->markQueuedForCurrentNumbering($now);
    }

    #[\Override]
    public function failIfSyncing(SetId $id, SyncError $error, \DateTimeImmutable $now): void
    {
        $set = $this->sets[$id->toString()] ?? null;
        if (null !== $set && SetStatus::Syncing === $set->status()) {
            $set->markFailed($error, $now);
        }
    }

    #[\Override]
    public function trackedSetsToRefresh(\DateTimeImmutable $staleBefore, \DateTimeImmutable $stuckBefore): array
    {
        $due = array_values(array_filter(
            $this->tracked(),
            static fn (Set $set): bool => $set->isDueForRefresh($staleBefore, $stuckBefore),
        ));
        usort($due, static fn (Set $a, Set $b): int => $a->code() <=> $b->code());

        return $due;
    }

    #[\Override]
    public function trackedReadySetIds(): array
    {
        $ready = array_filter($this->tracked(), static fn (Set $set): bool => SetStatus::Ready === $set->status());

        return array_values(array_map(static fn (Set $set): SetId => $set->id(), $ready));
    }

    /**
     * @return array<string, Set> the sets a demand exists for or an admin enabled
     */
    private function tracked(): array
    {
        return array_filter($this->sets, fn (Set $set): bool => $set->enabledByAdmin() || $this->demands->hasDemand($set->id()->toString()));
    }

    /**
     * Release date descending, undated last, then code.
     */
    private function newestFirst(Set $a, Set $b): int
    {
        $left = $a->releaseDate();
        $right = $b->releaseDate();
        if (null === $left || null === $right) {
            if ($left !== $right) {
                return null === $left ? 1 : -1;
            }
        } elseif ($left != $right) {
            return $right <=> $left;
        }

        return $a->code() <=> $b->code();
    }
}
