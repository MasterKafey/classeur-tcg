<?php

declare(strict_types=1);

namespace App\Tests\Integration\Identity;

use App\Identity\Application\Command\ConfirmEmail;
use App\Identity\Application\Command\ConfirmEmailHandler;
use App\Identity\Application\Command\ResetPassword;
use App\Identity\Application\Command\ResetPasswordHandler;
use App\Identity\Domain\CardLanguage;
use App\Identity\Domain\DisplayName;
use App\Identity\Domain\Email;
use App\Identity\Domain\Handle;
use App\Identity\Domain\HashedPassword;
use App\Identity\Domain\Port\PasswordHasher;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\Port\VerificationTokenRepository;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Identity\Domain\VerificationToken;
use App\Identity\Domain\VerificationTokenId;
use App\Shared\Application\TransactionalSession;
use App\Tests\Identity\UserFactory;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\SpyEventPublisher;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The token is consumed in the same transaction as the user is saved: a failed save leaves the link usable.
 */
final class TokenConsumptionAtomicityTest extends KernelTestCase
{
    private const TOKEN = 'le-jeton-envoye-par-e-mail';

    private FrozenClock $clock;

    protected function setUp(): void
    {
        $this->clock = new FrozenClock('2026-01-01 10:00:00+00:00');
    }

    public function test_a_failed_save_leaves_the_confirmation_token_usable(): void
    {
        $user = $this->pendingUser();
        $this->issue($user, TokenPurpose::EmailConfirmation);
        $handler = new ConfirmEmailHandler(
            $this->usersFailingOnSave(),
            $this->tokens(),
            new SpyEventPublisher(),
            $this->clock,
            self::getContainer()->get(TransactionalSession::class),
        );

        $this->expectSaveFailure(static fn () => $handler(new ConfirmEmail(self::TOKEN)));

        $this->assertTokenStillUsable();
    }

    public function test_a_failed_save_leaves_the_reset_token_usable(): void
    {
        $user = $this->pendingUser();
        $this->issue($user, TokenPurpose::PasswordReset);
        $handler = new ResetPasswordHandler(
            $this->usersFailingOnSave(),
            $this->tokens(),
            self::getContainer()->get(PasswordHasher::class),
            new SpyEventPublisher(),
            $this->clock,
            self::getContainer()->get(TransactionalSession::class),
        );

        $this->expectSaveFailure(static fn () => $handler(new ResetPassword(self::TOKEN, 'un-nouveau-mot-de-passe')));

        $this->assertTokenStillUsable();
    }

    private function expectSaveFailure(\Closure $handle): void
    {
        try {
            $handle();
            self::fail('expected the save to fail');
        } catch (\RuntimeException $error) {
            self::assertSame('save failed', $error->getMessage());
        }
    }

    private function assertTokenStillUsable(): void
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
        $token = $this->tokens()->findByHash(hash('sha256', self::TOKEN));
        self::assertNotNull($token);
        self::assertNull($token->consumedAt());
        self::assertTrue($token->isUsableAt($this->clock->now()));
    }

    private function pendingUser(): User
    {
        $user = User::register(
            UserId::generate(),
            Email::fromString('jean@exemple.fr'),
            DisplayName::fromString('Jean'),
            UserFactory::uniqueHandle(),
            HashedPassword::fromString('hashed:ancien'),
            CardLanguage::French,
            $this->clock->now(),
        );
        self::getContainer()->get(UserRepository::class)->save($user);

        return $user;
    }

    private function issue(User $user, TokenPurpose $purpose): void
    {
        $this->tokens()->save(VerificationToken::issue(VerificationTokenId::generate(), $user->id(), $purpose, hash('sha256', self::TOKEN), $this->clock->now()));
    }

    private function tokens(): VerificationTokenRepository
    {
        return self::getContainer()->get(VerificationTokenRepository::class);
    }

    private function usersFailingOnSave(): UserRepository
    {
        $users = self::getContainer()->get(UserRepository::class);

        return new class($users) implements UserRepository {
            public function __construct(private readonly UserRepository $inner)
            {
            }

            public function save(User $user): void
            {
                throw new \RuntimeException('save failed');
            }

            public function get(UserId $id): User
            {
                return $this->inner->get($id);
            }

            public function getFresh(UserId $id): User
            {
                return $this->inner->getFresh($id);
            }

            public function findByEmail(Email $email): ?User
            {
                return $this->inner->findByEmail($email);
            }

            public function findByHandle(Handle $handle): ?User
            {
                return $this->inner->findByHandle($handle);
            }

            public function handleExists(Handle $handle): bool
            {
                return $this->inner->handleExists($handle);
            }

            public function takenHandlesWithPrefix(string $prefix): array
            {
                return $this->inner->takenHandlesWithPrefix($prefix);
            }

            public function remove(User $user): void
            {
                $this->inner->remove($user);
            }

            public function findPendingCreatedBefore(\DateTimeImmutable $limit): array
            {
                return $this->inner->findPendingCreatedBefore($limit);
            }

            public function countActiveAdmins(): int
            {
                return $this->inner->countActiveAdmins();
            }

            public function search(string $q, int $page, int $perPage): array
            {
                return $this->inner->search($q, $page, $perPage);
            }
        };
    }
}
