<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Exception\CorrectionPending;
use App\Catalog\Application\Exception\SameName;
use App\Catalog\Application\Identifiers;
use App\Catalog\Domain\Exception\CardNotFound;
use App\Catalog\Domain\Exception\InvalidCorrectionName;
use App\Catalog\Domain\Exception\InvalidLocalizedNames;
use App\Catalog\Domain\NameCorrection;
use App\Catalog\Domain\NameCorrectionId;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\NameCorrectionRepository;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

/**
 * Records a pending proposal and returns its identifier. The card is never touched.
 */
final readonly class ProposeNameCorrectionHandler implements CommandHandler
{
    public function __construct(
        private CardRepository $cards,
        private NameCorrectionRepository $corrections,
        private Clock $clock,
    ) {
    }

    /**
     * @throws CardNotFound
     * @throws InvalidCorrectionName
     * @throws InvalidLocalizedNames
     * @throws SameName              the card already has this name in this language
     * @throws CorrectionPending     the user already has a pending proposal for this card and language
     */
    public function __invoke(ProposeNameCorrection $command): string
    {
        $card = $this->cards->find(Identifiers::cardId($command->cardId)) ?? throw new CardNotFound();

        $correction = NameCorrection::propose(
            NameCorrectionId::generate(),
            $card->id(),
            $card->setId(),
            $command->language,
            $command->name,
            $command->userId,
            $this->clock->now(),
        );
        if ($card->names()->get($command->language) === $correction->proposedName()) {
            throw new SameName();
        }
        if ($this->corrections->hasPending($command->userId, $card->id(), $command->language)) {
            throw new CorrectionPending();
        }
        $this->corrections->save($correction);

        return $correction->id()->toString();
    }
}
