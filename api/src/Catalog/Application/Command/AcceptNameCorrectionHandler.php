<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Exception\CorrectionNotFound;
use App\Catalog\Application\Identifiers;
use App\Catalog\Domain\Exception\CardNotFound;
use App\Catalog\Domain\Exception\CorrectionAlreadyDecided;
use App\Catalog\Domain\Exception\InvalidCorrectionName;
use App\Catalog\Domain\NameCorrection;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\NameCorrectionRepository;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\TransactionalSession;
use App\Shared\Domain\Clock;

/**
 * Serialised with the synchronisation of the card's set (the lock of ValidateCardNameHandler), so that a merge
 * running meanwhile cannot lose the name; the card and the proposal are saved in the same transaction.
 * The proposal read here may be a copy taken before another administrator's decision (the lock does not refresh
 * it): its save, done first, is then refused by the repository with CorrectionAlreadyDecided and nothing is kept.
 */
final readonly class AcceptNameCorrectionHandler implements CommandHandler
{
    public function __construct(
        private CardRepository $cards,
        private NameCorrectionRepository $corrections,
        private TransactionalSession $transaction,
        private Clock $clock,
    ) {
    }

    /**
     * @throws CorrectionNotFound
     * @throws CorrectionAlreadyDecided
     * @throws InvalidCorrectionName
     * @throws CardNotFound
     */
    public function __invoke(AcceptNameCorrection $command): void
    {
        $correction = $this->corrections->find(Identifiers::correctionId($command->correctionId)) ?? throw new CorrectionNotFound();

        $this->transaction->transactional(
            function () use ($correction, $command): void {
                $this->accept($correction, $command);
            },
            'catalog.set_content.'.$correction->setId()->toString(),
        );
    }

    private function accept(NameCorrection $correction, AcceptNameCorrection $command): void
    {
        $card = $this->cards->find($correction->cardId()) ?? throw new CardNotFound();

        // Checks the state and the name first: nothing is changed when either is refused.
        $correction->accept($command->adminId, $command->name ?? $correction->proposedName(), $this->clock->now());
        $card->validateName($correction->language(), (string) $correction->acceptedName());

        $this->corrections->save($correction);
        $this->cards->save($card);
    }
}
