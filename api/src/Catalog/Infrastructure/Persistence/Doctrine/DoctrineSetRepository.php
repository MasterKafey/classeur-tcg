<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine;

use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetOrigin;
use App\Catalog\Domain\SetStatus;
use App\Catalog\Domain\SyncError;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\SetDemandRow;
use App\Catalog\Infrastructure\Persistence\Doctrine\Type\RegionalCodesType;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\NativeQuery;
use Doctrine\ORM\Query\ResultSetMappingBuilder;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DoctrineSetRepository implements SetRepository
{
    /** Words beyond this are ignored: each one adds a condition to the search. */
    private const MAX_WORDS = 10;

    public function __construct(private ManagerRegistry $registry)
    {
    }

    /**
     * The search forms (catalog_set_search) are derived here, in the same transaction as the set.
     */
    #[\Override]
    public function save(Set $set): void
    {
        $entityManager = $this->entityManager();
        $entityManager->wrapInTransaction(static function () use ($entityManager, $set): void {
            $entityManager->persist($set);
            $entityManager->flush();

            self::saveSearchRow($entityManager->getConnection(), $set);
        });
    }

    /**
     * DBAL only, with ON CONFLICT DO NOTHING: a violation of the unique (game, code), or of the unique reference of a
     * set added on demand, would close the entity manager.
     */
    #[\Override]
    public function add(Set $set): bool
    {
        $entityManager = $this->entityManager();

        return $entityManager->wrapInTransaction(static function () use ($entityManager, $set): bool {
            $connection = $entityManager->getConnection();
            $inserted = $connection->fetchOne(
                'INSERT INTO catalog_set (id, game, code, name, release_date, declared_card_count, source_ref, status, content_synced_at, sync_error, enabled_by_admin, status_changed_at, regional_codes, content_numbering, origin, region, printed_code, added_by)
                 VALUES (:id, :game, :code, :name, :release_date, :declared_card_count, :source_ref, :status, :content_synced_at, :sync_error, :enabled_by_admin, :status_changed_at, :regional_codes, :content_numbering, :origin, :region, :printed_code, :added_by)
                 ON CONFLICT DO NOTHING
                 RETURNING id',
                [
                    'id' => $set->id()->toString(),
                    'game' => $set->game()->toString(),
                    'code' => $set->code(),
                    'name' => $set->name(),
                    'release_date' => $set->releaseDate(),
                    'declared_card_count' => $set->declaredCardCount(),
                    'source_ref' => $set->sourceRef(),
                    'status' => $set->status()->value,
                    'content_synced_at' => $set->contentSyncedAt(),
                    'sync_error' => $set->syncError()?->value,
                    'enabled_by_admin' => $set->enabledByAdmin(),
                    'status_changed_at' => $set->statusChangedAt(),
                    'regional_codes' => $set->regionalCodes(),
                    'content_numbering' => $set->hasCurrentContentNumbering() ? Set::CONTENT_NUMBERING : 1,
                    'origin' => $set->origin()->value,
                    'region' => $set->region(),
                    'printed_code' => $set->printedCode() === $set->code() ? null : $set->printedCode(),
                    'added_by' => $set->addedBy(),
                ],
                [
                    'release_date' => 'date_immutable',
                    'declared_card_count' => ParameterType::INTEGER,
                    'content_synced_at' => 'datetimetz_immutable',
                    'enabled_by_admin' => ParameterType::BOOLEAN,
                    'status_changed_at' => 'datetimetz_immutable',
                    'regional_codes' => RegionalCodesType::NAME,
                    'content_numbering' => ParameterType::INTEGER,
                ],
            );
            if (false === $inserted) {
                return false;
            }

            self::saveSearchRow($connection, $set);

            return true;
        });
    }

    #[\Override]
    public function get(SetId $id): Set
    {
        return $this->entityManager()->find(Set::class, $id) ?? throw new SetNotFound();
    }

    #[\Override]
    public function findByCode(GameCode $game, string $code): ?Set
    {
        return $this->entityManager()->getRepository(Set::class)->findOneBy([
            'game' => $game,
            'code' => mb_strtoupper(trim($code)),
        ]);
    }

    #[\Override]
    public function ofGame(GameCode $game): array
    {
        /** @var list<Set> $sets */
        $sets = $this->entityManager()->getRepository(Set::class)->findBy(['game' => $game], ['code' => 'ASC']);

        return $sets;
    }

    #[\Override]
    public function findBySourceRef(GameCode $game, string $sourceRef): ?Set
    {
        $sets = $this->entityManager()->getRepository(Set::class)->findBy(['game' => $game, 'sourceRef' => $sourceRef], null, 2);

        return 1 === \count($sets) ? $sets[0] : null;
    }

    #[\Override]
    public function findByOriginRef(GameCode $game, SetOrigin $origin, string $sourceRef): ?Set
    {
        return $this->entityManager()->getRepository(Set::class)->findOneBy(['game' => $game, 'origin' => $origin, 'sourceRef' => $sourceRef]);
    }

    #[\Override]
    public function addedBy(string $userId): array
    {
        /** @var list<Set> $sets */
        $sets = $this->entityManager()->getRepository(Set::class)->findBy(['addedBy' => $userId], ['game' => 'ASC', 'code' => 'ASC']);

        return $sets;
    }

    /**
     * Raw SQL, then the unit of work is cleared (its sets would hold the old author): to be called alone, as the
     * account-deletion handler does.
     */
    #[\Override]
    public function forgetAuthor(string $userId): void
    {
        $entityManager = $this->entityManager();
        $entityManager->getConnection()->executeStatement('UPDATE catalog_set SET added_by = NULL WHERE added_by = :user', ['user' => $userId]);
        $entityManager->clear();
    }

    /**
     * A set matches when its code or one of its regional codes starts with the query, or when every word of the query
     * is in its name, its code or its regional codes, all compared as SearchText does. Ranking: 1) the code or a regional
     * code is the query, 2) the code is the query but for the zeros and punctuation, 3) the code or a regional code
     * starts with it, 4) the name starts with it, 5) the rest; then newest release first
     * (undated last), then code. One query returning the sets themselves; the name matching uses the trigram index.
     */
    #[\Override]
    public function search(GameCode $game, string $q, int $limit, int $offset = 0): array
    {
        $q = mb_strtolower(trim($q));
        $parameters = ['game' => $game->toString(), 'limit' => max(0, $limit), 'offset' => max(0, $offset)];

        if (mb_strlen($q) < 2) {
            return $this->sets(
                'SELECT {select} FROM catalog_set s WHERE s.game = :game ORDER BY s.release_date DESC NULLS LAST, s.code ASC LIMIT :limit OFFSET :offset',
                $parameters,
            );
        }

        $words = [];
        foreach (preg_split('/\s+/u', $q) ?: [] as $word) {
            if ('' !== SearchText::normalize($word) && \count($words) < self::MAX_WORDS) {
                $words[] = $word;
            }
        }
        if ([] === $words) {
            return [];
        }

        $everyWord = [];
        foreach ($words as $i => $word) {
            $everyWord[] = "(n.normalized_name LIKE :word{$i} OR n.normalized_code LIKE :codeWord{$i} OR n.normalized_aliases LIKE :codeWord{$i})";
            $parameters['word'.$i] = '%'.SearchText::normalize($word).'%';
            $parameters['codeWord'.$i] = '%'.SearchText::codeKey($word).'%';
        }
        $everyWord = implode(' AND ', $everyWord);
        $codeStarts = '(s.code ILIKE :codePrefix OR n.normalized_code LIKE :keyPrefix OR n.normalized_aliases LIKE :aliasPrefix)';

        return $this->sets(
            "SELECT {select}
             FROM catalog_set s
             JOIN catalog_set_search n ON n.set_id = s.id
             WHERE s.game = :game
               AND ({$codeStarts} OR ({$everyWord}))
             ORDER BY
                 CASE
                     WHEN lower(s.code) = :q OR n.normalized_aliases LIKE :alias THEN 0
                     WHEN n.normalized_code = :key THEN 1
                     WHEN {$codeStarts} THEN 2
                     WHEN starts_with(n.normalized_name, :name) THEN 3
                     ELSE 4
                 END,
                 s.release_date DESC NULLS LAST,
                 s.code ASC
             LIMIT :limit OFFSET :offset",
            $parameters + [
                'q' => $q,
                'key' => SearchText::codeKey($q),
                'name' => SearchText::normalize($q),
                'codePrefix' => self::escapeLike($q).'%',
                'keyPrefix' => SearchText::codeKey($q).'%',
                // The keys are letters and digits only, each between spaces: no wildcard to escape.
                'alias' => '% '.SearchText::codeKey($q).' %',
                'aliasPrefix' => '% '.SearchText::codeKey($q).'%',
            ],
        );
    }

    #[\Override]
    public function adminList(GameCode $game, string $q, int $limit): array
    {
        $q = trim($q);
        $parameters = ['game' => $game->toString(), 'limit' => max(0, $limit)];
        if ('' === $q) {
            $where = '(s.enabled_by_admin OR f.followers > 0)';
        } else {
            $where = '(s.code ILIKE :like OR s.name ILIKE :like)';
            $parameters['like'] = '%'.self::escapeLike($q).'%';
        }

        $rows = $this->nativeQuery(
            'SELECT {select}, COALESCE(f.followers, 0) AS followers
             FROM catalog_set s
             LEFT JOIN (SELECT set_id, COUNT(*) AS followers FROM catalog_set_demand GROUP BY set_id) f ON f.set_id = s.id
             WHERE s.game = :game AND '.$where.'
             ORDER BY s.release_date DESC NULLS LAST, s.code ASC
             LIMIT :limit',
            $parameters,
            withFollowers: true,
        )->getResult();
        \assert(\is_array($rows));

        $result = [];
        foreach ($rows as $row) {
            \assert(\is_array($row) && $row[0] instanceof Set && is_numeric($row['followers']));
            $result[] = ['set' => $row[0], 'followers' => (int) $row['followers']];
        }

        return $result;
    }

    #[\Override]
    public function ofIds(array $ids): array
    {
        return $this->loadInOrder(array_values(array_unique(array_map(static fn (SetId $id): string => $id->toString(), $ids))));
    }

    /**
     * One conditional UPDATE: of two concurrent callers, only one changes the row (same idea as consume() of
     * the verification tokens). A set already loaded in the entity manager gets the new status so that a later save()
     * cannot write its old status back.
     */
    #[\Override]
    public function transitionToQueued(SetId $id, bool $force, \DateTimeImmutable $now): bool
    {
        if ($force) {
            return $this->queueWhere($id, $now, 'TRUE', []);
        }

        return $this->queueWhere($id, $now, 'status IN (:from)', ['from' => [SetStatus::Listed->value, SetStatus::Failed->value]]);
    }

    /**
     * The same criteria as Set::markQueuedForCurrentNumbering(), checked by the UPDATE itself.
     */
    #[\Override]
    public function requeueForCurrentNumbering(SetId $id, \DateTimeImmutable $now): bool
    {
        return $this->queueWhere($id, $now, 'status = :ready AND content_numbering < :numbering', [
            'ready' => SetStatus::Ready->value,
            'numbering' => Set::CONTENT_NUMBERING,
        ]);
    }

    /**
     * The same criteria as Set::isDueForRefresh(), checked by the UPDATE itself: since it also moves
     * status_changed_at to now, a second caller finds the set no longer due.
     */
    #[\Override]
    public function requeueIfDue(SetId $id, \DateTimeImmutable $staleBefore, \DateTimeImmutable $stuckBefore, \DateTimeImmutable $now): bool
    {
        return $this->queueWhere(
            $id,
            $now,
            '((status = :failed AND (sync_error IS DISTINCT FROM :source_empty OR status_changed_at < :stale_before))
              OR (status = :ready AND content_synced_at < :stale_before)
              OR (status IN (:in_progress) AND status_changed_at < :stuck_before))',
            [
                'failed' => SetStatus::Failed->value,
                'source_empty' => SyncError::SourceEmpty->value,
                'ready' => SetStatus::Ready->value,
                'stale_before' => $staleBefore,
                'in_progress' => [SetStatus::Queued->value, SetStatus::Syncing->value],
                'stuck_before' => $stuckBefore,
            ],
        );
    }

    /**
     * DBAL only: after an unexpected error the EntityManager may be closed (UnitOfWork::commit() closes it when a
     * flush fails). A closed manager is reset, otherwise every later message of the same worker would fail too.
     */
    #[\Override]
    public function failIfSyncing(SetId $id, SyncError $error, \DateTimeImmutable $now): void
    {
        $connection = $this->registry->getConnection();
        \assert($connection instanceof Connection);
        $changed = $connection->fetchOne(
            'UPDATE catalog_set SET status = :failed, sync_error = :error, status_changed_at = :now
             WHERE id = :id AND status = :syncing RETURNING id',
            ['failed' => SetStatus::Failed->value, 'error' => $error->value, 'now' => $now, 'id' => $id->toString(), 'syncing' => SetStatus::Syncing->value],
            ['now' => 'datetimetz_immutable'],
        );

        $entityManager = $this->entityManager();
        if (!$entityManager->isOpen()) {
            $this->registry->resetManager();

            return;
        }
        if (false === $changed) {
            return;
        }

        $this->updateLoaded($id, ['status' => SetStatus::Failed, 'syncError' => $error, 'statusChangedAt' => $now]);
    }

    #[\Override]
    public function trackedSetsToRefresh(\DateTimeImmutable $staleBefore, \DateTimeImmutable $stuckBefore): array
    {
        /** @var list<Set> $sets */
        $sets = $this->entityManager()->createQuery(
            'SELECT s FROM '.Set::class.' s
             WHERE (s.enabledByAdmin = true OR EXISTS (SELECT 1 FROM '.SetDemandRow::class.' d WHERE d.setId = s.id))
               AND (
                   (s.status = :failed AND (s.syncError IS NULL OR s.syncError <> :sourceEmpty OR s.statusChangedAt < :before))
                   OR (s.status = :ready AND s.contentSyncedAt < :before)
                   OR (s.status IN (:inProgress) AND s.statusChangedAt < :stuckBefore)
               )
             ORDER BY s.code ASC',
        )
            ->setParameter('failed', SetStatus::Failed)
            ->setParameter('sourceEmpty', SyncError::SourceEmpty)
            ->setParameter('ready', SetStatus::Ready)
            ->setParameter('before', $staleBefore, 'datetimetz_immutable')
            ->setParameter('inProgress', [SetStatus::Queued->value, SetStatus::Syncing->value], ArrayParameterType::STRING)
            ->setParameter('stuckBefore', $stuckBefore, 'datetimetz_immutable')
            ->getResult();

        return $sets;
    }

    #[\Override]
    public function trackedReadySetIds(): array
    {
        /** @var list<string> $ids */
        $ids = $this->entityManager()->getConnection()->fetchFirstColumn(
            'SELECT s.id FROM catalog_set s
             WHERE s.status = :ready
               AND (s.enabled_by_admin OR EXISTS (SELECT 1 FROM catalog_set_demand d WHERE d.set_id = s.id))
             ORDER BY s.code ASC',
            ['ready' => SetStatus::Ready->value],
        );

        return array_map(SetId::fromString(...), $ids);
    }

    /**
     * Moves the set to queued with one conditional UPDATE, when $condition holds.
     *
     * @param array<string, mixed> $parameters named in $condition; a list is bound as strings, a date as a timestamptz
     */
    private function queueWhere(SetId $id, \DateTimeImmutable $now, string $condition, array $parameters): bool
    {
        $types = ['now' => 'datetimetz_immutable'];
        foreach ($parameters as $name => $value) {
            if (\is_array($value)) {
                $types[$name] = ArrayParameterType::STRING;
            } elseif ($value instanceof \DateTimeImmutable) {
                $types[$name] = 'datetimetz_immutable';
            }
        }

        $changed = $this->entityManager()->getConnection()->fetchOne(
            'UPDATE catalog_set SET status = :queued, status_changed_at = :now WHERE id = :id AND '.$condition.' RETURNING id',
            ['queued' => SetStatus::Queued->value, 'now' => $now, 'id' => $id->toString()] + $parameters,
            $types,
        );
        if (false === $changed) {
            return false;
        }

        $this->updateLoaded($id, ['status' => SetStatus::Queued, 'statusChangedAt' => $now]);

        return true;
    }

    /**
     * Gives a set already loaded in the entity manager the values just written behind its back. Not refresh(): the
     * entity has readonly properties, which the ORM cannot hydrate twice. The snapshot the ORM compares with gets them
     * too: the fields are no longer dirty, so a later save() does not write them again over a status a worker has set since.
     *
     * @param array<string, mixed> $values field => value
     */
    private function updateLoaded(SetId $id, array $values): void
    {
        $entityManager = $this->entityManager();
        $unitOfWork = $entityManager->getUnitOfWork();
        $loaded = $unitOfWork->tryGetById($id->toString(), Set::class);
        if (!$loaded instanceof Set) {
            return;
        }

        $metadata = $entityManager->getClassMetadata(Set::class);
        foreach ($values as $field => $value) {
            $metadata->setFieldValue($loaded, $field, $value);
            $unitOfWork->setOriginalEntityProperty(spl_object_id($loaded), $field, $value);
        }
    }

    /**
     * @param list<string> $ids
     *
     * @return list<Set>
     */
    private function loadInOrder(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        /** @var list<Set> $sets */
        $sets = $this->entityManager()->createQuery('SELECT s FROM '.Set::class.' s WHERE s.id IN (:ids)')
            ->setParameter('ids', $ids, ArrayParameterType::STRING)
            ->getResult();

        $position = array_flip($ids);
        usort($sets, static fn (Set $a, Set $b): int => $position[$a->id()->toString()] <=> $position[$b->id()->toString()]);

        return $sets;
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return list<Set>
     */
    private function sets(string $sql, array $parameters): array
    {
        /** @var list<Set> $sets */
        $sets = $this->nativeQuery($sql, $parameters)->getResult();

        return $sets;
    }

    /**
     * A native query returning the sets themselves, in the order of the SQL ({select} stands for their columns,
     * the table being aliased "s"), and the number of followers when asked ("followers" column of the SQL).
     *
     * @param array<string, mixed> $parameters
     */
    private function nativeQuery(string $sql, array $parameters, bool $withFollowers = false): NativeQuery
    {
        $entityManager = $this->entityManager();
        $mapping = new ResultSetMappingBuilder($entityManager);
        $mapping->addRootEntityFromClassMetadata(Set::class, 's');
        if ($withFollowers) {
            $mapping->addScalarResult('followers', 'followers', 'integer');
        }

        $query = $entityManager->createNativeQuery(str_replace('{select}', $mapping->generateSelectClause(), $sql), $mapping);
        foreach ($parameters as $name => $value) {
            $query->setParameter($name, $value, \in_array($name, ['limit', 'offset'], true) ? Types::INTEGER : null);
        }

        return $query;
    }

    private static function saveSearchRow(Connection $connection, Set $set): void
    {
        $connection->executeStatement(
            'INSERT INTO catalog_set_search (set_id, normalized_name, normalized_code, normalized_aliases) VALUES (:id, :name, :code, :aliases)
             ON CONFLICT (set_id) DO UPDATE SET normalized_name = EXCLUDED.normalized_name, normalized_code = EXCLUDED.normalized_code, normalized_aliases = EXCLUDED.normalized_aliases',
            [
                'id' => $set->id()->toString(),
                'name' => SearchText::normalize($set->name()),
                'code' => SearchText::codeKey($set->code()),
                'aliases' => SearchText::aliasKeys($set->aliasCodes()),
            ],
        );
    }

    private static function escapeLike(string $text): string
    {
        return addcslashes($text, '\%_');
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->registry->getManagerForClass(Set::class);
        \assert($entityManager instanceof EntityManagerInterface);

        return $entityManager;
    }
}
