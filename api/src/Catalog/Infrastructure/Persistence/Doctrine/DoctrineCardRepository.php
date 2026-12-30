<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine;

use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Printing;
use App\Catalog\Domain\PrintingDetails;
use App\Catalog\Domain\PrintingId;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\SetId;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DoctrineCardRepository implements CardRepository
{
    public function __construct(private ManagerRegistry $registry)
    {
    }

    /**
     * Cards come from ofSet() (or are new). Printings are only ever added: the ones already stored
     * stay, whatever the saved card knows about.
     */
    #[\Override]
    public function save(Card $card): void
    {
        $entityManager = $this->entityManager();
        $entityManager->wrapInTransaction(static function () use ($entityManager, $card): void {
            $entityManager->persist($card);
            $entityManager->flush();

            foreach ($card->printings() as $printing) {
                $entityManager->getConnection()->executeStatement(
                    'INSERT INTO catalog_printing (id, card_id, rarity, finish, cardmarket_id) VALUES (:id, :card, :rarity, :finish, :cardmarket_id) ON CONFLICT DO NOTHING',
                    [
                        'id' => $printing->id()->toString(),
                        'card' => $card->id()->toString(),
                        'rarity' => $printing->rarity()->toString(),
                        'finish' => $printing->finish()->value,
                        'cardmarket_id' => $printing->cardmarketId(),
                    ],
                );
                // A known id follows the source on the stored printing (found by its key), null never erases one.
                if (null !== $printing->cardmarketId()) {
                    $entityManager->getConnection()->executeStatement(
                        'UPDATE catalog_printing SET cardmarket_id = :cardmarket_id WHERE card_id = :card AND rarity = :rarity AND finish = :finish AND cardmarket_id IS DISTINCT FROM :cardmarket_id',
                        [
                            'cardmarket_id' => $printing->cardmarketId(),
                            'card' => $card->id()->toString(),
                            'rarity' => $printing->rarity()->toString(),
                            'finish' => $printing->finish()->value,
                        ],
                    );
                }
            }
        });
    }

    #[\Override]
    public function removeDuplicate(Card $duplicate, Card $kept): void
    {
        $entityManager = $this->entityManager();
        $entityManager->wrapInTransaction(static function () use ($entityManager, $duplicate, $kept): void {
            $connection = $entityManager->getConnection();
            $connection->executeStatement('UPDATE catalog_name_correction SET card_id = :kept WHERE card_id = :duplicate', ['kept' => $kept->id()->toString(), 'duplicate' => $duplicate->id()->toString()]);
            $connection->executeStatement('DELETE FROM catalog_printing WHERE card_id = :duplicate', ['duplicate' => $duplicate->id()->toString()]);
            $connection->executeStatement('DELETE FROM catalog_card WHERE id = :duplicate', ['duplicate' => $duplicate->id()->toString()]);
            foreach ($duplicate->printings() as $printing) {
                if ($entityManager->contains($printing)) {
                    $entityManager->detach($printing);
                }
            }
            if ($entityManager->contains($duplicate)) {
                $entityManager->detach($duplicate);
            }
        });
    }

    #[\Override]
    public function find(CardId $id): ?Card
    {
        $card = $this->entityManager()->find(Card::class, $id);
        if (null === $card) {
            return null;
        }
        $this->loadPrintings([$card]);

        return $card;
    }

    /**
     * The card is detached first: find() would hand back the copy the identity map holds, whatever the database says now.
     */
    #[\Override]
    public function findFresh(CardId $id): ?Card
    {
        $entityManager = $this->entityManager();
        $loaded = $entityManager->getUnitOfWork()->tryGetById($id->toString(), Card::class);
        if ($loaded instanceof Card) {
            $entityManager->detach($loaded);
        }

        return $this->find($id);
    }

    #[\Override]
    public function ofSet(SetId $setId): array
    {
        /** @var list<Card> $cards */
        $cards = $this->entityManager()->createQuery('SELECT c FROM '.Card::class.' c WHERE c.setId = :set ORDER BY c.number ASC')
            ->setParameter('set', $setId, 'catalog_set_id')
            ->getResult();
        if ([] === $cards) {
            return [];
        }
        $this->loadPrintings($cards);

        return $cards;
    }

    /**
     * Card keeps its printings in a plain array that the ORM does not manage: fill it in.
     *
     * @param non-empty-list<Card> $cards
     */
    private function loadPrintings(array $cards): void
    {
        $entityManager = $this->entityManager();

        /** @var list<Printing> $printings */
        $printings = $entityManager->createQuery('SELECT p FROM '.Printing::class.' p WHERE p.cardId IN (:cards) ORDER BY p.id ASC')
            ->setParameter('cards', array_map(static fn (Card $card): string => $card->id()->toString(), $cards), ArrayParameterType::STRING)
            ->getResult();

        $byCard = [];
        foreach ($printings as $printing) {
            $byCard[$printing->cardId()->toString()][] = $printing;
        }

        $property = new \ReflectionProperty(Card::class, 'printings');
        foreach ($cards as $card) {
            $property->setValue($card, $byCard[$card->id()->toString()] ?? []);
        }
    }

    #[\Override]
    public function setIdsWithMissingImages(array $setIds, \DateTimeImmutable $attemptedBefore): array
    {
        $wanted = array_values(array_unique(array_map(static fn (SetId $id): string => $id->toString(), $setIds)));
        if ([] === $wanted) {
            return [];
        }

        /** @var list<string> $missing */
        $missing = $this->entityManager()->getConnection()->fetchFirstColumn(
            'SELECT DISTINCT set_id FROM catalog_card
             WHERE set_id IN (:sets) AND image_key IS NULL AND (image_attempted_at IS NULL OR image_attempted_at < :attempted_before)',
            ['sets' => $wanted, 'attempted_before' => $attemptedBefore],
            ['sets' => ArrayParameterType::STRING, 'attempted_before' => 'datetimetz_immutable'],
        );

        return array_values(array_map(SetId::fromString(...), array_filter($wanted, static fn (string $id): bool => \in_array($id, $missing, true))));
    }

    #[\Override]
    public function printingDetails(array $ids): array
    {
        $wanted = array_values(array_unique(array_map(static fn (PrintingId $id): string => $id->toString(), $ids)));
        if ([] === $wanted) {
            return [];
        }

        /** @var list<array{id: string, card_id: string, set_id: string, game: string, set_code: string, set_name: string, number: string, names: string, rarity: string, rarity_label: string, rarity_short_label: string, finish: string, sort_order: int|string, cardmarket_id: int|string|null}> $rows */
        $rows = $this->entityManager()->getConnection()->fetchAllAssociative(
            'SELECT p.id, p.card_id, c.set_id, s.game, COALESCE(s.printed_code, s.code) AS set_code, s.name AS set_name, c.number, c.names, p.rarity,
                    COALESCE(r.label, p.rarity) AS rarity_label, COALESCE(r.short_label, p.rarity) AS rarity_short_label, p.finish,
                    COALESCE(r.sort_order, 900) AS sort_order, COALESCE(p.cardmarket_id, c.cardmarket_id) AS cardmarket_id
             FROM catalog_printing p
             JOIN catalog_card c ON c.id = p.card_id
             JOIN catalog_set s ON s.id = c.set_id
             LEFT JOIN catalog_rarity r ON r.game = s.game AND r.code = p.rarity
             WHERE p.id IN (:ids)',
            ['ids' => $wanted],
            ['ids' => ArrayParameterType::STRING],
        );

        $byId = [];
        foreach ($rows as $row) {
            /** @var array<string, string> $names */
            $names = json_decode($row['names'], true, flags: \JSON_THROW_ON_ERROR);
            $byId[$row['id']] = new PrintingDetails(
                PrintingId::fromString($row['id']),
                CardId::fromString($row['card_id']),
                SetId::fromString($row['set_id']),
                GameCode::fromString($row['game']),
                $row['set_code'],
                $row['set_name'],
                $row['number'],
                LocalizedNames::fromArray($names),
                RarityCode::fromString($row['rarity']),
                $row['rarity_label'],
                $row['rarity_short_label'],
                Finish::from($row['finish']),
                (int) $row['sort_order'],
                null === $row['cardmarket_id'] ? null : (int) $row['cardmarket_id'],
            );
        }

        return array_values(array_filter(array_map(static fn (string $id): ?PrintingDetails => $byId[$id] ?? null, $wanted)));
    }

    #[\Override]
    public function countBySets(array $setIds): array
    {
        $wanted = array_values(array_unique(array_map(static fn (SetId $id): string => $id->toString(), $setIds)));
        if ([] === $wanted) {
            return [];
        }

        /** @var list<array{set_id: string, total: int}> $rows */
        $rows = $this->entityManager()->getConnection()->fetchAllAssociative(
            'SELECT set_id, COUNT(*) AS total FROM catalog_card WHERE set_id IN (:sets) GROUP BY set_id',
            ['sets' => $wanted],
            ['sets' => ArrayParameterType::STRING],
        );

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['set_id']] = (int) $row['total'];
        }

        return $counts;
    }

    #[\Override]
    public function numbersBySets(array $setIds): array
    {
        $wanted = array_values(array_unique(array_map(static fn (SetId $id): string => $id->toString(), $setIds)));
        if ([] === $wanted) {
            return [];
        }

        /** @var list<array{id: string, set_id: string, number: string}> $rows */
        $rows = $this->entityManager()->getConnection()->fetchAllAssociative(
            'SELECT id, set_id, number FROM catalog_card WHERE set_id IN (:sets)',
            ['sets' => $wanted],
            ['sets' => ArrayParameterType::STRING],
        );

        $numbers = [];
        foreach ($rows as $row) {
            $numbers[$row['set_id']][$row['id']] = $row['number'];
        }

        return $numbers;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->registry->getManagerForClass(Card::class);
        \assert($entityManager instanceof EntityManagerInterface);

        return $entityManager;
    }
}
