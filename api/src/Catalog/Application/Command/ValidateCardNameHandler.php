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
 * Returns whether the name shown changed, through the command bus (like SyncSetList returns its result); false
 * means it was already correct (it is still recorded as validated). Nothing is written when the same name was
 * already validated.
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
                // What the lock gives is that this write cannot interleave with the merge of the set, which takes it for
                // its whole run. It does not give a fresh read: Doctrine's identity map hands back the entity read
                // above, so a merge finished meanwhile is not seen here (the merge itself keeps validated names).
                $card = $this->cards->find($id) ?? throw new CardNotFound();
                if ($card->isNameValidated($command->language, $command->name)) {
                    return false; // a relaunch: nothing to write
                }
                $changed = $card->validateName($command->language, $command->name);
                // Saved even when only the protection is new: the name then survives a change of the source.
                $this->cards->save($card);

                return $changed;
            },
            'catalog.set_content.'.$card->setId()->toString(),
        );
    }
}
