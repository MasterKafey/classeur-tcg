<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Application\Command\AcceptNameCorrection;
use App\Catalog\Application\Command\AcceptNameCorrectionHandler;
use App\Catalog\Application\Command\RejectNameCorrection;
use App\Catalog\Application\Command\RejectNameCorrectionHandler;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\Exception\CorrectionAlreadyDecided;
use App\Catalog\Domain\NameCorrection;
use App\Catalog\Domain\NameCorrectionId;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\NameCorrectionRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Infrastructure\Persistence\Doctrine\DoctrineCardRepository;
use App\Catalog\Infrastructure\Persistence\Doctrine\DoctrineNameCorrectionRepository;
use App\Shared\Application\TransactionalSession;
use App\Shared\Domain\Clock;
use App\Shared\Infrastructure\Persistence\DoctrineTransactionalSession;
use App\Tests\Catalog\NameCorrectionFixtures;
use App\Tests\Shared\SecondEntityManagerRegistry;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Two administrators decide the same proposal at the same time: each request has read it while still pending
 * (its own identity map), exactly one decision wins, the other gets CorrectionAlreadyDecided.
 */
final class ConcurrentNameCorrectionDecisionsTest extends KernelTestCase
{
    private const string ADMIN_1 = '0194f2d0-0000-7000-8000-00000000a001';
    private const string ADMIN_2 = '0194f2d0-0000-7000-8000-00000000a002';

    private Connection $connection;
    private Card $card;
    private NameCorrection $correction;
    /** The first administrator's request, on the application's EntityManager. */
    private AcceptNameCorrectionHandler $firstAccept;
    private RejectNameCorrectionHandler $firstReject;
    /** The second administrator's request, on another EntityManager (its own identity map). */
    private AcceptNameCorrectionHandler $secondAccept;
    private RejectNameCorrectionHandler $secondReject;

    protected function setUp(): void
    {
        $container = self::getContainer();
        $entityManager = $container->get('doctrine')->getManager();
        \assert($entityManager instanceof EntityManagerInterface);
        $this->connection = $entityManager->getConnection();
        $clock = $container->get(Clock::class);

        $cards = $container->get(CardRepository::class);
        $corrections = $container->get(NameCorrectionRepository::class);
        $set = NameCorrectionFixtures::set('RACE');
        $container->get(SetRepository::class)->save($set);
        $this->card = NameCorrectionFixtures::card($set);
        $cards->save($this->card);
        $this->correction = NameCorrection::propose(NameCorrectionId::generate(), $this->card->id(), $set->id(), 'fr', 'Magicien Sombre', '0194f2d0-0000-7000-8000-000000000001', new \DateTimeImmutable('2026-12-21 10:00:00+00:00'));
        $corrections->save($this->correction);
        $entityManager->clear();

        $this->firstAccept = new AcceptNameCorrectionHandler($cards, $corrections, $container->get(TransactionalSession::class), $clock);
        $this->firstReject = new RejectNameCorrectionHandler($corrections, $clock);

        $second = new SecondEntityManagerRegistry($entityManager);
        $secondCorrections = new DoctrineNameCorrectionRepository($second);
        $this->secondAccept = new AcceptNameCorrectionHandler(new DoctrineCardRepository($second), $secondCorrections, new DoctrineTransactionalSession($second, new NullLogger()), $clock);
        $this->secondReject = new RejectNameCorrectionHandler($secondCorrections, $clock);

        // The first request has read the proposal while it was still pending.
        self::assertNotNull($corrections->find($this->correction->id()));
    }

    public function test_two_acceptances_cannot_both_win(): void
    {
        ($this->secondAccept)(new AcceptNameCorrection($this->correction->id()->toString(), self::ADMIN_2, 'Nom du second'));

        try {
            ($this->firstAccept)(new AcceptNameCorrection($this->correction->id()->toString(), self::ADMIN_1, 'Nom du premier'));
            self::fail('expected CorrectionAlreadyDecided');
        } catch (CorrectionAlreadyDecided) {
        }

        self::assertSame(['status' => 'accepted', 'decided_by' => self::ADMIN_2, 'accepted_name' => 'Nom du second'], $this->storedCorrection());
        self::assertSame('Nom du second', $this->storedFrenchName());
    }

    public function test_an_acceptance_after_a_concurrent_refusal_is_refused_and_leaves_the_card(): void
    {
        ($this->secondReject)(new RejectNameCorrection($this->correction->id()->toString(), self::ADMIN_2));

        try {
            ($this->firstAccept)(new AcceptNameCorrection($this->correction->id()->toString(), self::ADMIN_1));
            self::fail('expected CorrectionAlreadyDecided');
        } catch (CorrectionAlreadyDecided) {
        }

        self::assertSame(['status' => 'rejected', 'decided_by' => self::ADMIN_2, 'accepted_name' => null], $this->storedCorrection());
        self::assertSame('Magicien des Ténèbres', $this->storedFrenchName());
    }

    public function test_a_refusal_after_a_concurrent_acceptance_is_refused(): void
    {
        ($this->secondAccept)(new AcceptNameCorrection($this->correction->id()->toString(), self::ADMIN_2));

        try {
            ($this->firstReject)(new RejectNameCorrection($this->correction->id()->toString(), self::ADMIN_1));
            self::fail('expected CorrectionAlreadyDecided');
        } catch (CorrectionAlreadyDecided) {
        }

        self::assertSame(['status' => 'accepted', 'decided_by' => self::ADMIN_2, 'accepted_name' => 'Magicien Sombre'], $this->storedCorrection());
        self::assertSame('Magicien Sombre', $this->storedFrenchName());
    }

    /**
     * @return array<string, mixed>
     */
    private function storedCorrection(): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT status, decided_by, accepted_name FROM catalog_name_correction WHERE id = :id',
            ['id' => $this->correction->id()->toString()],
        );
        self::assertIsArray($row);

        return $row;
    }

    private function storedFrenchName(): string
    {
        $names = $this->connection->fetchOne('SELECT names FROM catalog_card WHERE id = :id', ['id' => $this->card->id()->toString()]);
        self::assertIsString($names);
        $decoded = json_decode($names, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertIsString($decoded['fr'] ?? null);

        return $decoded['fr'];
    }
}
