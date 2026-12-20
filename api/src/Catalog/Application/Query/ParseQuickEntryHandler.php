<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Application\Identifiers;
use App\Catalog\Application\Port\GameRegistry;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\Exception\QuickEntryTooLong;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\RarityRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Printing;
use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;
use App\Shared\Application\QueryHandler;

/**
 * Reads the text with the rules of the game of the set, then gives each recognised version its printing.
 */
final readonly class ParseQuickEntryHandler implements QueryHandler
{
    /** Separators of the pieces, as in the quick-entry grammar. */
    private const SEPARATORS = '/[+\n,;]/u';

    public function __construct(
        private SetRepository $sets,
        private CardRepository $cards,
        private RarityRepository $rarities,
        private GameRegistry $games,
    ) {
    }

    /**
     * @throws SetNotFound
     * @throws QuickEntryTooLong
     */
    public function __invoke(ParseQuickEntry $query): QuickEntryResult
    {
        $text = mb_scrub($query->text, 'UTF-8');
        $this->assertWithinLimits($text);

        $set = $this->sets->get(Identifiers::setId($query->setId));
        $rules = $this->games->get($set->game())->rules();

        $rarities = $this->rarities->ofGame($set->game());
        $byCode = [];
        foreach ($rarities as $rarity) {
            $byCode[$rarity->code->toString()] = $rarity;
        }
        $sortOrder = static fn (RarityCode $code): int => isset($byCode[$code->toString()]) ? $byCode[$code->toString()]->sortOrder : Rarity::UNKNOWN_SORT_ORDER;

        /** @var array<string, Card> $cardsByNumber */
        $cardsByNumber = [];
        /** @var array<string, array<string, Printing>> $printings number, then rarity code */
        $printings = [];
        foreach ($this->cards->ofSet($set->id()) as $card) {
            $cardsByNumber[$card->number()] = $card;
            foreach ($card->printings() as $printing) {
                $code = $printing->rarity()->toString();
                $known = $printings[$card->number()][$code] ?? null;
                // Several finishes of one rarity: the normal one is the version typed in quick entry.
                if (null === $known || (Finish::Normal === $printing->finish() && Finish::Normal !== $known->finish())) {
                    $printings[$card->number()][$code] = $printing;
                }
            }
        }

        $raritiesByNumber = [];
        foreach ($printings as $number => $byRarity) {
            $codes = array_map(static fn (Printing $printing): RarityCode => $printing->rarity(), array_values($byRarity));
            usort($codes, static fn (RarityCode $a, RarityCode $b): int => [$sortOrder($a), $a->toString()] <=> [$sortOrder($b), $b->toString()]);
            $raritiesByNumber[(string) $number] = $codes;
        }

        $parse = $rules->parseQuickEntry($text, new QuickEntrySet($raritiesByNumber, $rarities));

        $lines = [];
        foreach ($parse->lines as $line) {
            $code = $line->rarity->toString();
            $card = $cardsByNumber[$line->number];
            $lines[] = [
                'printingId' => $printings[$line->number][$code]->id()->toString(),
                'cardId' => $card->id()->toString(),
                'number' => $line->number,
                'rarityCode' => $code,
                'rarityShortLabel' => isset($byCode[$code]) ? $byCode[$code]->shortLabel : $code,
                'quantity' => $line->quantity,
                'cardNames' => $card->names()->toArray(),
            ];
        }

        $rejected = [];
        foreach ($parse->rejected as $rejection) {
            $rejected[] = ['token' => $rejection->token, 'reason' => $rejection->reason->value];
        }

        return new QuickEntryResult($lines, $rejected);
    }

    private function assertWithinLimits(string $text): void
    {
        if (mb_strlen($text) > QuickEntryTooLong::MAX_CHARACTERS) {
            throw new QuickEntryTooLong();
        }

        $tokens = 0;
        foreach ((array) preg_split(self::SEPARATORS, $text) as $piece) {
            if ('' !== trim((string) $piece) && ++$tokens > QuickEntryTooLong::MAX_TOKENS) {
                throw new QuickEntryTooLong();
            }
        }
    }
}
