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

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->registry->getManagerForClass(VerificationToken::class);
        \assert($entityManager instanceof EntityManagerInterface);

        return $entityManager;
    }
}
