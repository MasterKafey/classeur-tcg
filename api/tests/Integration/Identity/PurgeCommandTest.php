<?php

declare(strict_types=1);

namespace App\Tests\Integration\Identity;

use App\Identity\Application\Command\PurgeStaleAccounts;
use App\Identity\Domain\CardLanguage;
use App\Identity\Domain\DisplayName;
use App\Identity\Domain\Email;
use App\Identity\Domain\Event\UserDeleted;
use App\Identity\Domain\HashedPassword;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\Port\VerificationTokenRepository;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use App\Identity\Domain\VerificationToken;
use App\Identity\Domain\VerificationTokenId;
use App\Identity\Infrastructure\Scheduler\IdentitySchedule;
use App\Tests\Identity\UserFactory;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Trigger\CronExpressionTrigger;

final class PurgeCommandTest extends KernelTestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->now = new \DateTimeImmutable();
    }

    public function test_it_removes_old_expired_tokens_and_old_unconfirmed_accounts_publishing_their_deletion(): void
    {
        $confirmed = $this->user('confirme@exemple.fr', '-30 days', confirmed: true);
        $oldPending = $this->user('ancien@exemple.fr', '-8 days');
        $recentPending = $this->user('recent@exemple.fr', '-6 days');
        // A reset link (1 hour) issued 26 hours ago expired 25 hours ago; one issued 24 hours ago, 23 hours ago.
        $this->token($confirmed, TokenPurpose::PasswordReset, 'expire-depuis-25h', '-26 hours');
        $this->token($confirmed, TokenPurpose::PasswordReset, 'expire-depuis-23h', '-24 hours');
        $this->token($recentPending, TokenPurpose::EmailConfirmation, 'valide', '-1 hour');
        $this->token($oldPending, TokenPurpose::EmailConfirmation, 'du-compte-purge', '-8 days');
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $transport->reset();

        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $tester = new CommandTester((new Application($kernel))->find('app:identity:purge'));
        $exit = $tester->execute([]);

        self::assertSame(0, $exit);
        self::assertStringContainsString('1 unconfirmed account', $tester->getDisplay());
        self::getContainer()->get('doctrine')->getManager()->clear();
        $users = self::getContainer()->get(UserRepository::class);
        self::assertNull($users->findByEmail($oldPending->email()));
        self::assertNotNull($users->findByEmail($recentPending->email()));
        self::assertNotNull($users->findByEmail($confirmed->email()));
        $tokens = self::getContainer()->get(VerificationTokenRepository::class);
        self::assertNull($tokens->findByHash(hash('sha256', 'expire-depuis-25h')));
        self::assertNull($tokens->findByHash(hash('sha256', 'du-compte-purge')));
        self::assertNotNull($tokens->findByHash(hash('sha256', 'expire-depuis-23h')));
        self::assertNotNull($tokens->findByHash(hash('sha256', 'valide')));

        $deleted = array_values(array_filter(
            array_map(static fn (Envelope $envelope): object => $envelope->getMessage(), $transport->getSent()),
            static fn (object $message): bool => $message instanceof UserDeleted,
        ));
        self::assertCount(1, $deleted);
        self::assertTrue($oldPending->id()->equals($deleted[0]->userId));
        $transport->reset();
    }

    public function test_it_removes_the_expired_rate_limiter_states_and_keeps_the_live_ones(): void
    {
        // The limiter states hold e-mail addresses and IPs in clear (e.g. "register:jean@exemple.fr"): an expired one
        // is deleted by the adapter only when the same key is read again, so the daily purge prunes the pool.
        $pool = self::getContainer()->get('cache.rate_limiter');
        $pool->clear();
        $pool->save($pool->getItem('register-expired')->set('register:ancien@exemple.fr')->expiresAfter(1));
        $pool->save($pool->getItem('register-live')->set('register:recent@exemple.fr')->expiresAfter(3600));
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        // Both written a minute ago: the first one expired 59 seconds ago, the second one is still live.
        $connection->executeStatement('UPDATE cache_items SET item_time = item_time - 60');
        self::assertSame(2, $connection->fetchOne('SELECT COUNT(*)::int FROM cache_items'));

        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        self::assertSame(0, (new CommandTester((new Application($kernel))->find('app:identity:purge')))->execute([]));

        self::assertSame(1, $connection->fetchOne('SELECT COUNT(*)::int FROM cache_items'));
        self::assertTrue($pool->getItem('register-live')->isHit());
        $pool->clear();
    }

    public function test_it_is_scheduled_every_day_at_four_in_paris_and_handled_by_the_command_bus(): void
    {
        $recurring = array_values(self::getContainer()->get(IdentitySchedule::class)->getSchedule()->getRecurringMessages());
        self::assertCount(1, $recurring);
        $trigger = $recurring[0]->getTrigger();
        self::assertInstanceOf(CronExpressionTrigger::class, $trigger);
        self::assertSame('0 4 * * *', (string) $trigger);
        $next = $trigger->getNextRunDate(new \DateTimeImmutable('2026-12-19 12:00:00', new \DateTimeZone('UTC')));
        self::assertNotNull($next);
        self::assertSame('Europe/Paris', $next->getTimezone()->getName());
        self::assertSame('04:00', $next->format('H:i'));

        $messages = iterator_to_array($recurring[0]->getProvider()->getMessages(new MessageContext('identity', 'id', $trigger, new \DateTimeImmutable())), false);
        self::assertCount(1, $messages);
        self::assertInstanceOf(PurgeStaleAccounts::class, $messages[0]);

        // What the worker does with a message of scheduler_identity: the routable bus picks the default bus.
        $envelope = self::getContainer()->get('messenger.routable_message_bus')->dispatch(new Envelope($messages[0]));
        self::assertNotEmpty($envelope->all(HandledStamp::class));
    }

    private function user(string $email, string $createdAgo, bool $confirmed = false): User
    {
        $createdAt = $this->now->modify($createdAgo);
        $user = User::register(UserId::generate(), Email::fromString($email), DisplayName::fromString('Jean'), UserFactory::uniqueHandle(), HashedPassword::fromString('hashed:x'), CardLanguage::French, $createdAt);
        if ($confirmed) {
            $user->confirmEmail($createdAt);
        }
        $user->pullEvents();
        self::getContainer()->get(UserRepository::class)->save($user);

        return $user;
    }

    private function token(User $user, TokenPurpose $purpose, string $token, string $issuedAgo): void
    {
        self::getContainer()->get(VerificationTokenRepository::class)->save(
            VerificationToken::issue(VerificationTokenId::generate(), $user->id(), $purpose, hash('sha256', $token), $this->now->modify($issuedAgo)),
        );
    }
}
