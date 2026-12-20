<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Identifiers;
use App\Catalog\Domain\Exception\CardNotFound;
use App\Catalog\Domain\Exception\InvalidLocalizedNames;
use App\Catalog\Domain\Port\CardRepository;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\TransactionalSession;

/**
 * Returns whether the name changed, through the command bus (like SyncSetList returns its result).
 * Serialised with the synchronisation of the card's set, so that a merge running meanwhile cannot lose it.
 */
final readonly class ValidateCardNameHandler implements CommandHandler
{
    public function __construct(
        private CardRepository $cards,
        private TransactionalSession $transaction,
    ) {
    }

    /**
     * @throws CardNotFound
     * @throws InvalidLocalizedNames for an unsupported language or a blank name
     */
    public function __invoke(ValidateCardName $command): bool
    {
        $id = Identifiers::cardId($command->cardId);
        $card = $this->cards->find($id) ?? throw new CardNotFound();

        return $this->transaction->transactional(
            function () use ($id, $command): bool {
                // Read again under the lock: a merge may have saved the card meanwhile.
                $card = $this->cards->find($id) ?? throw new CardNotFound();
                if (!$card->validateName($command->language, $command->name)) {
                    return false;
                }
                $this->cards->save($card);

                return true;
            },
            'catalog.set_content.'.$card->setId()->toString(),
        );
    }
}
