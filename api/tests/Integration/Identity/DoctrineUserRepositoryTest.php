<?php

declare(strict_types=1);

namespace App\Tests\Integration\Identity;

use App\Identity\Domain\CardLanguage;
use App\Identity\Domain\DisplayName;
use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\EmailAlreadyUsed;
use App\Identity\Domain\HashedPassword;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\User;
use App\Tests\Contract\Identity\UserRepositoryContract;
use App\Tests\Identity\UserFactory;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineUserRepositoryTest extends KernelTestCase
{
    use UserRepositoryContract;

    protected function userRepository(): UserRepository
    {
        return self::getContainer()->get(UserRepository::class);
    }

    protected function forgetLoadedUsers(): void
    {
        $registry = self::getContainer()->get('doctrine');
        $registry->getManager()->clear();
    }

    /**
     * Only the e-mail constraint, recognised by its name, means "e-mail already used": another unique violation
     * (here the primary key) is not disguised as one.
     */
    public function test_another_unique_violation_is_not_reported_as_an_email_conflict(): void
    {
        $repository = $this->userRepository();
        $user = $this->newUser('jean@exemple.fr');
        $repository->save($user);
        $this->forgetLoadedUsers();

        $sameId = User::register($user->id(), Email::fromString('autre@exemple.fr'), DisplayName::fromString('Autre'), UserFactory::uniqueHandle(), HashedPassword::fromString('$argon2id$hash'), CardLanguage::French, new \DateTimeImmutable());

        $error = null;
        try {
            $repository->save($sameId);
        } catch (\Throwable $caught) {
            $error = $caught;
        }

        self::assertNotInstanceOf(EmailAlreadyUsed::class, $error, 'a primary key conflict is not an e-mail conflict');
        self::assertInstanceOf(UniqueConstraintViolationException::class, $error);
        self::assertStringContainsString('identity_user_pkey', $error->getMessage());
    }

    /**
     * A handle stored before a rule change (here, a word reserved since) still loads: the account stays usable.
     */
    public function test_a_stored_handle_is_not_validated_again_on_load(): void
    {
        $repository = $this->userRepository();
        $user = $this->newUser('jean@exemple.fr', handle: 'jean');
        $repository->save($user);
        $connection = self::getContainer()->get('doctrine')->getConnection();
        self::assertInstanceOf(\Doctrine\DBAL\Connection::class, $connection);
        $connection->executeStatement("UPDATE identity_user SET handle = 'admin' WHERE id = ?", [$user->id()->toString()]);
        $this->forgetLoadedUsers();

        self::assertSame('admin', $repository->get($user->id())->handle()->toString());
    }
}
