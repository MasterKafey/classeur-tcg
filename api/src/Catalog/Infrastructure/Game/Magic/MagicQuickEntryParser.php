<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Magic;

use App\Catalog\Domain\Finish;
use App\Catalog\Domain\QuickEntry\QuickEntryLine;
use App\Catalog\Domain\QuickEntry\QuickEntryParse;
use App\Catalog\Domain\QuickEntry\QuickEntryRejection;
use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Domain\QuickEntry\RejectionReason;

/**
 * Reads quick-entry text such as "123a f + 45 etched*2 + 2x 7★": a collector number, an optional finish
 * (f, foil, e, etched) and an optional quantity. One Magic number has one rarity, so none is typed.
 */
final class MagicQuickEntryParser
{
    /** Separators of the pieces. */
    public const SEPARATORS = '/[+\n,;]/u';
    private const TRAILING_QUANTITY = '/^(.*?)\s*[*x×]\s*(\d+)$/u';
    private const LEADING_QUANTITY = '/^(\d+)\s*[*x×]\s*(.+)$/u';
    private const TRAILING_FINISH = '/^(.+?)\s*(foil|f|etched|e)$/u';
    private const NUMBER_AND_WORD = '/^(\S+)\s+\S+$/u';

    public function parse(string $text, QuickEntrySet $set): QuickEntryParse
    {
        $lines = [];
        $rejected = [];

        foreach ((array) preg_split(self::SEPARATORS, mb_scrub($text, 'UTF-8')) as $piece) {
            $token = trim((string) $piece);
            if ('' === $token) {
                continue;
            }

            $read = $this->read(mb_strtolower($token), $set);
            if ($read instanceof RejectionReason) {
                $rejected[] = new QuickEntryRejection($token, $read);
                continue;
            }
            [$number, $typedFinish, $quantity] = $read;

            if ($quantity < QuickEntryLine::MIN_QUANTITY || $quantity > QuickEntryLine::MAX_QUANTITY) {
                $rejected[] = new QuickEntryRejection($token, RejectionReason::InvalidQuantity);
                continue;
            }

            $rarity = $set->raritiesOf($number)[0] ?? null;
            if (null === $rarity) {
                $rejected[] = new QuickEntryRejection($token, RejectionReason::UnknownRarity);
                continue;
            }

            $finishes = $set->finishesOf($number, $rarity);
            if (null !== $typedFinish) {
                if ([] === array_filter($finishes, static fn (Finish $finish): bool => $finish === $typedFinish)) {
                    $rejected[] = new QuickEntryRejection($token, RejectionReason::FinishNotInCard);
                    continue;
                }
                $finish = $typedFinish;
            } else {
                $finish = \in_array(Finish::Normal, $finishes, true) ? Finish::Normal : ($finishes[0] ?? Finish::Normal);
            }

            $lines[] = new QuickEntryLine($number, $rarity, $quantity, $finish);
        }

        return new QuickEntryParse($lines, $rejected);
    }

    /**
     * The readings of a lowercase piece, most literal first: the whole text, then a trailing quantity
     * ("45 e x2"), then a leading one ("2x 45"). The first that names a number of the set wins.
     *
     * @return array{string, ?Finish, int}|RejectionReason
     */
    private function read(string $piece, QuickEntrySet $set): array|RejectionReason
    {
        $candidates = [[$piece, 1]];
        if (1 === preg_match(self::TRAILING_QUANTITY, $piece, $m)) {
            $candidates[] = [$m[1], (int) $m[2]];
        }
        if (1 === preg_match(self::LEADING_QUANTITY, $piece, $m)) {
            $candidates[] = [$m[2], (int) $m[1]];
        }

        $reason = RejectionReason::UnknownNumber;
        foreach ($candidates as [$rest, $quantity]) {
            $found = $this->numberAndFinish($rest, $set);
            if (\is_array($found)) {
                return [$found[0], $found[1], $quantity];
            }
            if (RejectionReason::UnknownNumber !== $found) {
                $reason = $found;
            }
        }

        return $reason;
    }

    /**
     * A number alone is read as a number before any finish is looked for ("123e" can be a number).
     *
     * @return array{string, ?Finish}|RejectionReason
     */
    private function numberAndFinish(string $rest, QuickEntrySet $set): array|RejectionReason
    {
        $number = $set->numberMatching($rest);
        if (null !== $number) {
            return [$number, null];
        }
        if (1 === preg_match(self::TRAILING_FINISH, $rest, $m)) {
            $number = $set->numberMatching($m[1]);
            if (null !== $number) {
                return [$number, \in_array($m[2], ['e', 'etched'], true) ? Finish::Etched : Finish::Foil];
            }
        }
        if (1 === preg_match(self::NUMBER_AND_WORD, $rest, $m) && null !== $set->numberMatching($m[1])) {
            return RejectionReason::UnknownFinish;
        }

        return RejectionReason::UnknownNumber;
    }
}
