<?php

declare(strict_types=1);

namespace App\Catalog\Application;

use App\Catalog\Application\Query\FrenchEditionView;
use App\Catalog\Domain\FrenchEdition;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\RegionalNumberingRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;

/**
 * The French editions of sets, card by card (see FrenchEdition). Only a set whose content was merged by the current
 * numbering rules is read: the verified numbering names the numbers of that content (as the quick entry does).
 */
final readonly class FrenchEditions
{
    public function __construct(
        private SetRepository $sets,
        private CardRepository $cards,
        private RegionalNumberingRepository $numberings,
    ) {
    }

    /**
     * @param list<string> $setIds malformed or unknown ids are ignored
     *
     * @return array<string, FrenchEditionView> by set id, only the sets with a French edition
     */
    public function of(array $setIds): array
    {
        $ids = Identifiers::distinctSetIds($setIds);
        if ([] === $ids) {
            return [];
        }

        $editions = [];
        foreach ($this->sets->ofIds(array_values($ids)) as $set) {
            $edition = $this->editionOf($set);
            if (null !== $edition) {
                $editions[$set->id()->toString()] = [$set, $edition];
            }
        }
        if ([] === $editions) {
            return [];
        }

        $numbers = $this->cards->numbersBySets(array_map(static fn (array $entry): SetId => $entry[0]->id(), array_values($editions)));
        $views = [];
        foreach ($editions as $setId => [, $edition]) {
            $views[$setId] = self::view($edition, $numbers[$setId] ?? []);
        }

        return $views;
    }

    /**
     * The French edition of one set whose card numbers are known already.
     *
     * @param array<string, string> $cardNumbers card id => number
     */
    public function ofSet(Set $set, array $cardNumbers): ?FrenchEditionView
    {
        $edition = $this->editionOf($set);

        return null === $edition ? null : self::view($edition, $cardNumbers);
    }

    private function editionOf(Set $set): ?FrenchEdition
    {
        if (!$set->hasCurrentContentNumbering()) {
            return null;
        }

        return FrenchEdition::of($set->code(), $set->regionalCodes(), $this->numberings->of($set->id()));
    }

    /**
     * A French entry naming a number the set has no card for shows nothing here: the regional sync reports it.
     *
     * @param array<string, string> $cardNumbers card id => number
     */
    private static function view(FrenchEdition $edition, array $cardNumbers): FrenchEditionView
    {
        $numbers = [];
        foreach ($cardNumbers as $cardId => $number) {
            $french = $edition->numberOf((string) $number);
            if (null !== $french) {
                $numbers[(string) $cardId] = $french;
            }
        }

        return new FrenchEditionView($edition->code(), $numbers);
    }
}
