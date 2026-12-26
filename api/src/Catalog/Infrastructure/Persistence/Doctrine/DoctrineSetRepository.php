<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine;

use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetStatus;
use App\Catalog\Domain\SyncError;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\SetDemandRow;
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
    private const SHORT_QUERY_LIMIT = 25;

    public function __construct(private ManagerRegistry $registry)
    {
    }

    /**
     * The normalised name (catalog_set_search) is derived here, in the same transaction as the set.
     */
    #[\Override]
    public function save(Set $set): void
    {
        $entityManager = $this->entityManager();
        $entityManager->wrapInTransaction(static function () use ($entityManager, $set): void {
            $entityManager->persist($set);
            $entityManager->flush();

            $entityManager->getConnection()->executeStatement(
                'INSERT INTO catalog_set_search (set_id, normalized_name) VALUES (:id, :name)
                 ON CONFLICT (set_id) DO UPDATE SET normalized_name = EXCLUDED.normalized_name',
                ['id' => $set->id()->toString(), 'name' => SearchText::normalize($set->name())],
            );
        });
    }

    /**
     * DBAL only, with ON CONFLICT DO NOTHING: a violation of the unique (game, code) would close the entity manager.
     */
    #[\Override]
    public function add(Set $set): bool
    {
        $entityManager = $this->entityManager();

        return $entityManager->wrapInTransaction(static function () use ($entityManager, $set): bool {
            $connection = $entityManager->getConnection();
            $inserted = $connection->fetchOne(
                'INSERT INTO catalog_set (id, game, code, name, release_date, declared_card_count, source_ref, status, content_synced_at, sync_error, enabled_by_admin, status_changed_at)
                 VALUES (:id, :game, :code, :name, :release_date, :declared_card_count, :source_ref, :status, :content_synced_at, :sync_error, :enabled_by_admin, :status_changed_at)
                 ON CONFLICT (game, code) DO NOTHING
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
                ],
                [
                    'release_date' => 'date_immutable',
                    'declared_card_count' => ParameterType::INTEGER,
                    'content_synced_at' => 'datetimetz_immutable',
                    'enabled_by_admin' => ParameterType::BOOLEAN,
                    'status_changed_at' => 'datetimetz_immutable',
                ],
            );
            if (false === $inserted) {
                return false;
            }

            $connection->executeStatement(
                'INSERT INTO catalog_set_search (set_id, normalized_name) VALUES (:id, :name)
                 ON CONFLICT (set_id) DO UPDATE SET normalized_name = EXCLUDED.normalized_name',
                ['id' => $set->id()->toString(), 'name' => SearchText::normalize($set->name())],
            );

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
    public function findBySourceRef(GameCode $game, string $sourceRef): ?Set
    {
        $sets = $this->entityManager()->getRepository(Set::class)->findBy(['game' => $game, 'sourceRef' => $sourceRef], null, 2);

        return 1 === \count($sets) ? $sets[0] : null;
    }

    /**
     * Ranking: 1) the code is the query, 2) the normalised name starts with the normalised query,
     * 3) the name contains it or the code starts with the query; then newest release first (undated last), then code.
     * One query: the matching uses the trigram indexes (LIKE) and returns the sets themselves.
     */
    #[\Override]
    public function search(GameCode $game, string $q, int $limit): array
    {
        $q = mb_strtolower(trim($q));

        if (mb_strlen($q) < 2) {
            return $this->sets(
                'SELECT {select} FROM catalog_set s WHERE s.game = :game ORDER BY s.release_date DESC NULLS LAST, s.code ASC LIMIT :limit',
                ['game' => $game->toString(), 'limit' => max(0, min($limit, self::SHORT_QUERY_LIMIT))],
            );
        }

        $normalized = SearchText::normalize($q);
        $parameters = ['q' => $q, 'normalized' => $normalized, 'game' => $game->toString(), 'limit' => max(0, $limit), 'codePrefix' => self::escapeLike($q).'%'];
        $nameContains = '';
        if ('' !== $normalized) {
            $nameContains = ' OR n.normalized_name LIKE :nameContains';
            $parameters['nameContains'] = '%'.self::escapeLike($normalized).'%';
        }

        return $this->sets(
            "SELECT {select}
             FROM catalog_set s
             JOIN catalog_set_search n ON n.set_id = s.id
             WHERE s.game = :game
               AND (s.code ILIKE :codePrefix{$nameContains})
             ORDER BY
                 CASE
                     WHEN lower(s.code) = :q THEN 0
                     WHEN CAST(:normalized AS text) <> '' AND starts_with(n.normalized_name, :normalized) THEN 1
                     ELSE 2
                 END,
                 s.release_date DESC NULLS LAST,
                 s.code ASC
             LIMIT :limit",
            $parameters,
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
            $query->setParameter($name, $value, 'limit' === $name ? Types::INTEGER : null);
        }

        return $query;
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
