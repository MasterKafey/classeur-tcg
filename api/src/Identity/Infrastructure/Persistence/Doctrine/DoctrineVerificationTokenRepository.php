<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine;

use App\Identity\Domain\Port\VerificationTokenRepository;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\UserId;
use App\Identity\Domain\VerificationToken;
use App\Identity\Domain\VerificationTokenId;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DoctrineVerificationTokenRepository implements VerificationTokenRepository
{
    public function __construct(private ManagerRegistry $registry)
    {
    }

    public function save(VerificationToken $token): void
    {
        $entityManager = $this->entityManager();
        $entityManager->persist($token);
        $entityManager->flush();
    }

    public function findByHash(string $hash): ?VerificationToken
    {
        return $this->entityManager()->getRepository(VerificationToken::class)->findOneBy(['hash' => $hash]);
    }

    public function consume(VerificationToken $token, \DateTimeImmutable $now): bool
    {
        $entityManager = $this->entityManager();

        // One conditional UPDATE: of two concurrent requests holding the same token, only one affects a row.
        $consumed = $entityManager->createQuery(
            'UPDATE '.VerificationToken::class.' t SET t.consumedAt = :now WHERE t.id = :id AND t.consumedAt IS NULL',
        )
            ->setParameter('now', $now, 'datetimetz_immutable')
            ->setParameter('id', $token->id(), 'identity_verification_token_id')
            ->execute();

        if (1 !== $consumed) {
            return false;
        }

        // Brings the loaded entity in line with the row.
        $token->consume($now);

        return true;
    }

    public function removeForUser(UserId $userId, ?TokenPurpose $purpose = null, ?VerificationTokenId $except = null): void
    {
        $entityManager = $this->entityManager();
        $criteria = ['userId' => $userId];
        if (null !== $purpose) {
            $criteria['purpose'] = $purpose;
        }

        foreach ($entityManager->getRepository(VerificationToken::class)->findBy($criteria) as $token) {
            if (null !== $except && $token->id()->equals($except)) {
                continue;
            }

            $entityManager->remove($token);
        }
        $entityManager->flush();
    }

    public function removeExpiredBefore(\DateTimeImmutable $limit): int
    {
        $removed = $this->entityManager()->createQuery('DELETE FROM '.VerificationToken::class.' t WHERE t.expiresAt < :limit')
            ->setParameter('limit', $limit, 'datetimetz_immutable')
            ->execute();
        \assert(\is_int($removed));

        return $removed;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->registry->getManagerForClass(VerificationToken::class);
        \assert($entityManager instanceof EntityManagerInterface);

        return $entityManager;
    }
}
