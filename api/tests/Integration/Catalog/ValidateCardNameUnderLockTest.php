<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Application\Command\ValidateCardName;
use App\Catalog\Application\Command\ValidateCardNameHandler;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\SetId;
use App\Shared\Application\TransactionalSession;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The card is read again under the lock of its set: what a merge of the set wrote before the lock was taken is not
 * written over, even when the card is already in the entity manager.
 */
final class ValidateCardNameUnderLockTest extends KernelTestCase
{
    public function test_a_change_of_another_language_made_before_the_lock_is_not_overwritten(): void
    {
        $container = self::getContainer();
        $cards = $container->get(CardRepository::class);
        $connection = $container->get(Connection::class);

        $card = Card::create(CardId::generate(), SetId::generate(), '001', LocalizedNames::fromArray(['en' => 'Dark Magician', 'fr' => 'Magicien']), [], '4242');
        $cards->save($card);

        // The handler reads the card first (to know its set); the merge of the set then renames it, before the lock is taken.
        $transaction = new class($container->get(TransactionalSession::class), $connection, $card->id()) implements TransactionalSession {
            public function __construct(
                private readonly TransactionalSession $inner,
                private readonly Connection $connection,
                private readonly CardId $id,
            ) {
            }

            public function transactional(callable $work, ?string $lock = null): mixed
            {
                $this->connection->executeStatement(
                    'UPDATE catalog_card SET names = :names WHERE id = :id',
                    ['names' => json_encode(['en' => 'Dark Magician', 'fr' => 'Magicien', 'de' => 'Dunkler Magier'], \JSON_THROW_ON_ERROR), 'id' => $this->id->toString()],
                );

                return $this->inner->transactional($work, $lock);
            }
        };

        $changed = (new ValidateCardNameHandler($cards, $transaction))(new ValidateCardName($card->id()->toString(), 'fr', 'Magicien Sombre'));

        self::assertTrue($changed);
        $container->get('doctrine')->getManager()->clear();
        $stored = $cards->find($card->id());
        self::assertNotNull($stored);
        self::assertSame('Magicien Sombre', $stored->names()->get('fr'));
        self::assertSame('Dunkler Magier', $stored->names()->get('de'), 'the concurrent change survives');
        self::assertSame(['fr' => 'Magicien Sombre'], $stored->validatedNames());
    }
}
