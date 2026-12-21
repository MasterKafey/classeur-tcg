<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Domain\NameCorrection;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\SetRepository;

/**
 * Describes proposals with the card and the set they are about. Catalog never deletes a card or a set: one that
 * is missing is a logic error.
 */
final readonly class NameCorrectionViewFactory
{
    public function __construct(
        private CardRepository $cards,
        private SetRepository $sets,
    ) {
    }

    /**
     * @param list<NameCorrection>  $corrections
     * @param array<string, string> $authorNames user id => display name; an author missing from it gets null
     *
     * @return list<NameCorrectionView>
     */
    public function views(array $corrections, array $authorNames = []): array
    {
        $setIds = [];
        foreach ($corrections as $correction) {
            $setIds[$correction->setId()->toString()] = $correction->setId();
        }
        $codes = [];
        foreach ($this->sets->ofIds(array_values($setIds)) as $set) {
            $codes[$set->id()->toString()] = $set->code();
        }

        $views = [];
        foreach ($corrections as $correction) {
            $card = $this->cards->find($correction->cardId()) ?? throw new \LogicException('A proposal names a card that does not exist.');
            $author = $correction->proposedBy();
            $views[] = new NameCorrectionView(
                $correction->id()->toString(),
                $card->id()->toString(),
                $correction->setId()->toString(),
                $codes[$correction->setId()->toString()] ?? throw new \LogicException('A proposal names a set that does not exist.'),
                $card->number(),
                $correction->language(),
                $card->names()->get($correction->language()),
                $card->names()->get('en'),
                $correction->proposedName(),
                $correction->status()->value,
                $author,
                null === $author ? null : ($authorNames[$author] ?? null),
                $correction->proposedAt()->format(\DateTimeInterface::ATOM),
                $correction->decidedAt()?->format(\DateTimeInterface::ATOM),
                $correction->acceptedName(),
            );
        }

        return $views;
    }
}
