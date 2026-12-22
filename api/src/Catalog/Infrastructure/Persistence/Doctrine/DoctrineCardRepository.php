<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine;

use App\Catalog\Domain\Card;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Printing;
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
                    'INSERT INTO catalog_printing (id, card_id, rarity, finish) VALUES (:id, :card, :rarity, :finish) ON CONFLICT DO NOTHING',
                    [
                        'id' => $printing->id()->toString(),
                        'card' => $card->id()->toString(),
                        'rarity' => $printing->rarity()->toString(),
                        'finish' => $printing->finish()->value,
                    ],
                );
            }
        });
    }

    #[\Override]
    public function ofSet(SetId $setId): array
    {
        $entityManager = $this->entityManager();

        /** @var list<Card> $cards */
        $cards = $entityManager->createQuery('SELECT c FROM '.Card::class.' c WHERE c.setId = :set ORDER BY c.number ASC')
            ->setParameter('set', $setId, 'catalog_set_id')
            ->getResult();
        if ([] === $cards) {
            return [];
        }

        /** @var list<Printing> $printings */
        $printings = $entityManager->createQuery('SELECT p FROM '.Printing::class.' p WHERE p.cardId IN (:cards) ORDER BY p.id ASC')
            ->setParameter('cards', array_map(static fn (Card $card): string => $card->id()->toString(), $cards), ArrayParameterType::STRING)
            ->getResult();

        $byCard = [];
        foreach ($printings as $printing) {
            $byCard[$printing->cardId()->toString()][] = $printing;
        }

        // Card keeps its printings in a plain array that the ORM does not manage: fill it in.
        $property = new \ReflectionProperty(Card::class, 'printings');
        foreach ($cards as $card) {
            $property->setValue($card, $byCard[$card->id()->toString()] ?? []);
        }

        return $cards;
    }

    #[\Override]
    public function setIdsWithMissingImages(array $setIds): array
    {
        $wanted = array_values(array_unique(array_map(static fn (SetId $id): string => $id->toString(), $setIds)));
        if ([] === $wanted) {
            return [];
        }

        /** @var list<string> $missing */
        $missing = $this->entityManager()->getConnection()->fetchFirstColumn(
            'SELECT DISTINCT set_id FROM catalog_card WHERE set_id IN (:sets) AND image_key IS NULL',
            ['sets' => $wanted],
            ['sets' => ArrayParameterType::STRING],
        );

        return array_values(array_map(SetId::fromString(...), array_filter($wanted, static fn (string $id): bool => \in_array($id, $missing, true))));
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->registry->getManagerForClass(Card::class);
        \assert($entityManager instanceof EntityManagerInterface);

        return $entityManager;
    }
}
