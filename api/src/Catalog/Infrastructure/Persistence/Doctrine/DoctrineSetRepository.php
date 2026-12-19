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
use Doctrine\ORM\EntityManagerInterface;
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

    /**
     * Ranking: 1) the code is the query, 2) the normalised name starts with the normalised query,
     * 3) the name contains it or the code starts with the query; then newest release first (undated last), then code.
     */
    #[\Override]
    public function search(GameCode $game, string $q, int $limit): array
    {
        $q = mb_strtolower(trim($q));
        $connection = $this->entityManager()->getConnection();

        if (mb_strlen($q) < 2) {
            $ids = $connection->fetchFirstColumn(
                'SELECT id FROM catalog_set WHERE game = :game ORDER BY release_date DESC NULLS LAST, code ASC LIMIT :limit',
                ['game' => $game->toString(), 'limit' => max(0, min($limit, self::SHORT_QUERY_LIMIT))],
                ['limit' => ParameterType::INTEGER],
            );
        } else {
            $ids = $connection->fetchFirstColumn(
                "WITH query AS (SELECT CAST(:q AS text) AS q, CAST(:normalized AS text) AS normalized)
                 SELECT s.id
                 FROM catalog_set s
                 JOIN catalog_set_search n ON n.set_id = s.id
                 CROSS JOIN query
                 WHERE s.game = :game
                   AND (
                       lower(s.code) = query.q
                       OR starts_with(lower(s.code), query.q)
                       OR (query.normalized <> '' AND strpos(n.normalized_name, query.normalized) > 0)
                   )
                 ORDER BY
                     CASE
                         WHEN lower(s.code) = query.q THEN 0
                         WHEN query.normalized <> '' AND starts_with(n.normalized_name, query.normalized) THEN 1
                         ELSE 2
                     END,
                     s.release_date DESC NULLS LAST,
                     s.code ASC
                 LIMIT :limit",
                ['q' => $q, 'normalized' => SearchText::normalize($q), 'game' => $game->toString(), 'limit' => max(0, $limit)],
                ['limit' => ParameterType::INTEGER],
            );
        }

        /** @var list<string> $ids */
        return $this->loadInOrder($ids);
    }

    /**
     * One conditional UPDATE: of two concurrent callers, only one changes the row (same idea as consume() of
     * the verification tokens). A set already loaded in the entity manager gets the new status so that a later save()
     * cannot write its old status back.
     */
    #[\Override]
    public function transitionToQueued(SetId $id, bool $force): bool
    {
        $entityManager = $this->entityManager();
        $from = $force
            ? [SetStatus::Listed->value, SetStatus::Failed->value, SetStatus::Ready->value]
            : [SetStatus::Listed->value, SetStatus::Failed->value];

        $changed = $entityManager->getConnection()->fetchOne(
            'UPDATE catalog_set SET status = :queued WHERE id = :id AND status IN (:from) RETURNING id',
            ['queued' => SetStatus::Queued->value, 'id' => $id->toString(), 'from' => $from],
            ['from' => ArrayParameterType::STRING],
        );
        if (false === $changed) {
            return false;
        }

        $loaded = $entityManager->getUnitOfWork()->tryGetById($id->toString(), Set::class);
        if ($loaded instanceof Set) {
            // Not refresh(): the entity has readonly properties, which the ORM cannot hydrate twice.
            $entityManager->getClassMetadata(Set::class)->setFieldValue($loaded, 'status', SetStatus::Queued);
            // And the snapshot the ORM compares with: the field is no longer dirty, so a later save() does not
            // write 'queued' again over a status a worker has set since.
            $entityManager->getUnitOfWork()->setOriginalEntityProperty(spl_object_id($loaded), 'status', SetStatus::Queued);
        }

        return true;
    }

    /**
     * DBAL only: after an unexpected error the EntityManager may be closed (wrapInTransaction() closes it).
     * A closed manager is reset, otherwise every later message of the same worker would fail too.
     */
    #[\Override]
    public function failIfSyncing(SetId $id, SyncError $error): void
    {
        $connection = $this->registry->getConnection();
        \assert($connection instanceof Connection);
        $changed = $connection->fetchOne(
            'UPDATE catalog_set SET status = :failed, sync_error = :error WHERE id = :id AND status = :syncing RETURNING id',
            ['failed' => SetStatus::Failed->value, 'error' => $error->value, 'id' => $id->toString(), 'syncing' => SetStatus::Syncing->value],
        );

        $entityManager = $this->entityManager();
        if (!$entityManager->isOpen()) {
            $this->registry->resetManager();

            return;
        }
        if (false === $changed) {
            return;
        }

        $loaded = $entityManager->getUnitOfWork()->tryGetById($id->toString(), Set::class);
        if ($loaded instanceof Set) {
            $metadata = $entityManager->getClassMetadata(Set::class);
            $unitOfWork = $entityManager->getUnitOfWork();
            foreach (['status' => SetStatus::Failed, 'syncError' => $error] as $field => $value) {
                $metadata->setFieldValue($loaded, $field, $value);
                $unitOfWork->setOriginalEntityProperty(spl_object_id($loaded), $field, $value);
            }
        }
    }

    #[\Override]
    public function trackedSetsToRefresh(\DateTimeImmutable $before): array
    {
        /** @var list<Set> $sets */
        $sets = $this->entityManager()->createQuery(
            'SELECT s FROM '.Set::class.' s
             WHERE (s.enabledByAdmin = true OR EXISTS (SELECT 1 FROM '.SetDemandRow::class.' d WHERE d.setId = s.id))
               AND (s.status = :failed OR (s.status = :ready AND s.contentSyncedAt < :before))
             ORDER BY s.code ASC',
        )
            ->setParameter('failed', SetStatus::Failed)
            ->setParameter('ready', SetStatus::Ready)
            ->setParameter('before', $before, 'datetimetz_immutable')
            ->getResult();

        return $sets;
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

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->registry->getManagerForClass(Set::class);
        \assert($entityManager instanceof EntityManagerInterface);

        return $entityManager;
    }
}
