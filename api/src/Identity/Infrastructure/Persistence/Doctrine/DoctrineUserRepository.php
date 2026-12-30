<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine;

use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\EmailAlreadyUsed;
use App\Identity\Domain\Exception\HandleAlreadyUsed;
use App\Identity\Domain\Exception\UserNotFound;
use App\Identity\Domain\Handle;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Identity\Domain\UserStatus;
use App\Shared\Infrastructure\Persistence\UniqueConstraint;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DoctrineUserRepository implements UserRepository
{
    private const EMAIL_UNIQUE_CONSTRAINT = 'uniq_identity_user_email';
    private const HANDLE_UNIQUE_CONSTRAINT = 'uniq_identity_user_handle';

    /**
     * The registry is injected rather than the EntityManager: a failed flush closes the
     * EntityManager for good, so a fresh one must be read from the registry after a reset.
     */
    public function __construct(private ManagerRegistry $registry)
    {
    }

    public function save(User $user): void
    {
        $entityManager = $this->entityManager();

        try {
            $entityManager->persist($user);
            $entityManager->flush();
        } catch (UniqueConstraintViolationException $exception) {
            // Recognised by the name of the violated constraint: any other unique violation is not an e-mail or
            // handle conflict.
            $conflict = match (UniqueConstraint::nameOf($exception)) {
                self::EMAIL_UNIQUE_CONSTRAINT => new EmailAlreadyUsed(previous: $exception),
                self::HANDLE_UNIQUE_CONSTRAINT => new HandleAlreadyUsed(previous: $exception),
                default => throw $exception,
            };

            // The failed flush closed the EntityManager: give the application a fresh one.
            $this->registry->resetManager();

            throw $conflict;
        }
    }

    public function get(UserId $id): User
    {
        return $this->entityManager()->find(User::class, $id) ?? throw new UserNotFound();
    }

    public function getFresh(UserId $id): User
    {
        $entityManager = $this->entityManager();
        $cached = $entityManager->getUnitOfWork()->tryGetById($id, User::class);
        if (false !== $cached) {
            // find() would return this cached instance, and refresh() cannot rewrite the readonly fields of the
            // entity: forget the instance so that the row is hydrated again.
            $entityManager->detach($cached);
        }

        return $entityManager->find(User::class, $id) ?? throw new UserNotFound();
    }

    public function findByEmail(Email $email): ?User
    {
        return $this->entityManager()->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    public function findByHandle(Handle $handle): ?User
    {
        return $this->entityManager()->getRepository(User::class)->findOneBy(['handle' => $handle]);
    }

    public function handleExists(Handle $handle): bool
    {
        return false !== $this->entityManager()->getConnection()->fetchOne(
            'SELECT 1 FROM identity_user WHERE handle = ?',
            [$handle->toString()],
        );
    }

    public function takenHandlesWithPrefix(string $prefix): array
    {
        // "!" is the LIKE escape character, so that %, _ and ! in the prefix match literally.
        $pattern = strtr($prefix, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        /** @var list<string> $handles */
        $handles = $this->entityManager()->getConnection()->fetchFirstColumn(
            "SELECT handle FROM identity_user WHERE handle LIKE ? ESCAPE '!'",
            [$pattern],
        );

        return $handles;
    }

    public function remove(User $user): void
    {
        $entityManager = $this->entityManager();
        $managed = $entityManager->find(User::class, $user->id());
        if (null === $managed) {
            return;
        }

        $entityManager->remove($managed);
        $entityManager->flush();
    }

    public function findPendingCreatedBefore(\DateTimeImmutable $limit): array
    {
        /** @var list<User> $users */
        $users = $this->entityManager()->createQuery(
            'SELECT u FROM '.User::class.' u WHERE u.status = :status AND u.createdAt < :limit ORDER BY u.createdAt ASC, u.id ASC',
        )
            ->setParameter('status', UserStatus::Pending)
            ->setParameter('limit', $limit, 'datetimetz_immutable')
            ->getResult();

        return $users;
    }

    public function countActiveAdmins(): int
    {
        return (int) $this->entityManager()->createQuery(
            'SELECT COUNT(u.id) FROM '.User::class.' u WHERE u.admin = true AND u.status = :status',
        )->setParameter('status', UserStatus::Active)->getSingleScalarResult();
    }

    public function search(string $q, int $page, int $perPage): array
    {
        // "!" is the LIKE escape character, so that %, _ and ! typed by the user match literally.
        $pattern = '%'.strtr(mb_strtolower(trim($q)), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $entityManager = $this->entityManager();
        $where = "WHERE LOWER(u.email) LIKE :pattern ESCAPE '!' OR LOWER(u.displayName) LIKE :pattern ESCAPE '!'";

        $total = (int) $entityManager->createQuery('SELECT COUNT(u.id) FROM '.User::class.' u '.$where)
            ->setParameter('pattern', $pattern)
            ->getSingleScalarResult();

        /** @var list<User> $items */
        $items = $entityManager->createQuery('SELECT u FROM '.User::class.' u '.$where.' ORDER BY u.createdAt ASC, u.id ASC')
            ->setParameter('pattern', $pattern)
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage)
            ->getResult();

        return ['items' => $items, 'total' => $total];
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->registry->getManagerForClass(User::class);
        \assert($entityManager instanceof EntityManagerInterface);

        return $entityManager;
    }
}
