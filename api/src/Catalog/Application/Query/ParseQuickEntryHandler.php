<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Application\Identifiers;
use App\Catalog\Application\Port\GameRegistry;
use App\Catalog\Application\Port\QuickEntryContents;
use App\Catalog\Domain\Exception\QuickEntryTooLong;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\Port\GameModule;
use App\Catalog\Domain\Port\RarityRepository;
use App\Catalog\Domain\Port\RegionalNumberingRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Domain\QuickEntry\RejectionReason;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\RegionalNumbering;
use App\Shared\Application\QueryHandler;

/**
 * Reads the text with the rules of the game of the set, then gives each recognised version its printing. The set's
 * code, regional codes and regional numbering let the rules read the numbers as printed on regional cards.
 */
final readonly class ParseQuickEntryHandler implements QueryHandler
{
    public function __construct(
        private SetRepository $sets,
        private QuickEntryContents $contents,
        private RarityRepository $rarities,
        private GameRegistry $games,
        private RegionalNumberingRepository $numberings,
    ) {
    }

    /**
     * @throws SetNotFound
     * @throws QuickEntryTooLong
     */
    public function __invoke(ParseQuickEntry $query): QuickEntryResult
    {
        $text = mb_scrub($query->text, 'UTF-8');
        if (mb_strlen($text) > QuickEntryTooLong::MAX_CHARACTERS) {
            throw new QuickEntryTooLong();
        }

        // The limits come first: a text over them is refused whatever the set. The separators belong to the game,
        // which is not known yet: the fewest pieces any game finds is a floor, checked again with the set's game.
        $this->assertWithinPieceLimit($text, array_map(static fn (GameModule $game): string => $game->rules()->quickEntrySeparators(), $this->games->all()));

        $set = $this->sets->get(Identifiers::setId($query->setId));
        $rules = $this->games->get($set->game())->rules();
        $this->assertWithinPieceLimit($text, [$rules->quickEntrySeparators()]);

        $rarities = $this->rarities->ofGame($set->game());
        $byCode = [];
        foreach ($rarities as $rarity) {
            $byCode[$rarity->code->toString()] = $rarity;
        }
        $sortOrder = static fn (RarityCode $code): int => isset($byCode[$code->toString()]) ? $byCode[$code->toString()]->sortOrder : Rarity::UNKNOWN_SORT_ORDER;

        $content = $this->contents->of($set->id());
        $cardsByNumber = $content->cards;
        $printings = $content->printings;

        $raritiesByNumber = [];
        $finishesByNumber = [];
        foreach ($printings as $number => $byRarity) {
            $codes = [];
            foreach ($byRarity as $code => $byFinish) {
                $codes[] = RarityCode::fromString((string) $code);
                $finishesByNumber[(string) $number][(string) $code] = array_values(array_filter(
                    Finish::cases(),
                    static fn (Finish $finish): bool => isset($byFinish[$finish->value]),
                ));
            }
            usort($codes, static fn (RarityCode $a, RarityCode $b): int => [$sortOrder($a), $a->toString()] <=> [$sortOrder($b), $b->toString()]);
            $raritiesByNumber[(string) $number] = $codes;
        }

        $parse = $rules->parseQuickEntry($text, new QuickEntrySet(
            $raritiesByNumber,
            $rarities,
            $finishesByNumber,
            // The code printed on the cards: a set added on demand may be stored under a code of its own.
            $set->printedCode(),
            $set->regionalCodes()->distinctCodes(),
            // A content merged with the old numbering: the regional numbering would point at the wrong cards.
            $set->hasCurrentContentNumbering() ? $this->numberings->of($set->id()) : RegionalNumbering::none(),
        ));

        $lines = [];
        $rejected = [];
        foreach ($parse->lines as $line) {
            $code = $line->rarity->toString();
            $reason = match (true) {
                !isset($printings[$line->number]) => RejectionReason::UnknownNumber,
                !isset($printings[$line->number][$code]) => RejectionReason::RarityNotInCard,
                !isset($printings[$line->number][$code][$line->finish->value]) => RejectionReason::FinishNotInCard,
                default => null,
            };
            if (null !== $reason) {
                // A game's rules named a version the set does not have: refused like any unknown piece.
                $rejected[] = ['token' => $line->token ?? $line->number, 'reason' => $reason->value];
                continue;
            }

            $card = $cardsByNumber[$line->number];
            $lines[] = [
                'printingId' => $printings[$line->number][$code][$line->finish->value],
                'cardId' => $card['cardId'],
                'number' => $line->number,
                'rarityCode' => $code,
                'rarityShortLabel' => isset($byCode[$code]) ? $byCode[$code]->shortLabel : $code,
                'quantity' => $line->quantity,
                'finish' => $line->finish->value,
                'cardNames' => $card['names'],
            ];
        }

        foreach ($parse->rejected as $rejection) {
            $rejected[] = ['token' => $rejection->token, 'reason' => $rejection->reason->value];
        }

        return new QuickEntryResult($lines, $rejected);
    }

    /**
     * @param list<string> $separators the expressions of the games to try: refused when each of them finds too many pieces
     *
     * @throws QuickEntryTooLong
     */
    private function assertWithinPieceLimit(string $text, array $separators): void
    {
        $fewest = null;
        foreach ($separators as $expression) {
            $pieces = 0;
            foreach ((array) preg_split($expression, $text) as $piece) {
                if ('' !== trim((string) $piece)) {
                    ++$pieces;
                }
            }
            $fewest = null === $fewest ? $pieces : min($fewest, $pieces);
        }
        if (null !== $fewest && $fewest > QuickEntryTooLong::MAX_TOKENS) {
            throw new QuickEntryTooLong();
        }
    }
}
