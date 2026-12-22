<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine;

use App\Catalog\Domain\CardId;
use App\Catalog\Domain\CorrectionStatus;
use App\Catalog\Domain\Exception\CorrectionAlreadyDecided;
use App\Catalog\Domain\NameCorrection;
use App\Catalog\Domain\NameCorrectionId;
use App\Catalog\Domain\Port\NameCorrectionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DoctrineNameCorrectionRepository implements NameCorrectionRepository
{
    public function __construct(private ManagerRegistry $registry)
    {
    }

    /**
     * The version column makes the update conditional: a copy read before another decision was saved is refused.
     * Doctrine closes the EntityManager when a flush fails; it is reset so that the request can go on.
     */
    #[\Override]
    public function save(NameCorrection $correction): void
    {
        $entityManager = $this->entityManager();
        $entityManager->persist($correction);
        try {
            $entityManager->flush();
        } catch (OptimisticLockException $error) {
            $this->registry->resetManager();

            throw new CorrectionAlreadyDecided(previous: $error);
        }
    }

    #[\Override]
    public function find(NameCorrectionId $id): ?NameCorrection
    {
        return $this->entityManager()->find(NameCorrection::class, $id);
    }

    #[\Override]
    public function hasPending(string $userId, CardId $cardId, string $language): bool
    {
        return (bool) $this->entityManager()->getConnection()->fetchOne(
            'SELECT EXISTS (SELECT 1 FROM catalog_name_correction
                WHERE proposed_by = :user AND card_id = :card AND language = :language AND status = :status)',
            ['user' => $userId, 'card' => $cardId->toString(), 'language' => $language, 'status' => CorrectionStatus::Pending->value],
        );
    }

    #[\Override]
    public function page(?CorrectionStatus $status, int $page, int $perPage): array
    {
        $perPage = max(1, $perPage);
        $builder = $this->entityManager()->createQueryBuilder()
            ->select('c')
            ->from(NameCorrection::class, 'c')
            ->orderBy('c.proposedAt', 'DESC')
            ->addOrderBy('c.id', 'DESC')
            ->setFirstResult((max(1, $page) - 1) * $perPage)
            ->setMaxResults($perPage);
        $count = $this->entityManager()->createQueryBuilder()->select('COUNT(c.id)')->from(NameCorrection::class, 'c');
        if (null !== $status) {
            $builder->where('c.status = :status')->setParameter('status', $status);
            $count->where('c.status = :status')->setParameter('status', $status);
        }

        /** @var list<NameCorrection> $items */
        $items = $builder->getQuery()->getResult();

        return ['items' => $items, 'total' => (int) $count->getQuery()->getSingleScalarResult()];
    }

    #[\Override]
    public function ofUser(string $userId): array
    {
        /** @var list<NameCorrection> $items */
        $items = $this->entityManager()->createQueryBuilder()
            ->select('c')
            ->from(NameCorrection::class, 'c')
            ->where('c.proposedBy = :user')
            ->setParameter('user', $userId)
            ->orderBy('c.proposedAt', 'DESC')
            ->addOrderBy('c.id', 'DESC')
            ->getQuery()
            ->getResult();

        return $items;
    }

    #[\Override]
    public function removeOfUser(string $userId): void
    {
        $this->entityManager()->getConnection()->executeStatement(
            'DELETE FROM catalog_name_correction WHERE proposed_by = :user',
            ['user' => $userId],
        );
        $this->entityManager()->clear();
    }

    #[\Override]
    public function forgetDecider(string $adminId): void
    {
        $this->entityManager()->getConnection()->executeStatement(
            'UPDATE catalog_name_correction SET decided_by = NULL WHERE decided_by = :admin',
            ['admin' => $adminId],
        );
        $this->entityManager()->clear();
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->registry->getManagerForClass(NameCorrection::class);
        \assert($entityManager instanceof EntityManagerInterface);

        return $entityManager;
    }
}
