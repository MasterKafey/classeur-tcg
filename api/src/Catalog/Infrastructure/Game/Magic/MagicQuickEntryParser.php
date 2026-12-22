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
    private const GLUED_LEADING_QUANTITY = '/^\d+[*x×]\s+\S/u';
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

            $lines[] = new QuickEntryLine($number, $rarity, $quantity, $finish, $token);
        }

        return new QuickEntryParse($lines, $rejected);
    }

    /**
     * The readings of a lowercase piece: the whole text, else a trailing quantity ("45 e x2") and a leading one
     * ("2x 45"). When both name a number of the set, a marker glued to a leading integer and followed by a space
     * ("2x 123", "2* 123") means the leading quantity; anything else ("2 x 123", "123*2") the trailing one.
     *
     * @return array{string, ?Finish, int}|RejectionReason
     */
    private function read(string $piece, QuickEntrySet $set): array|RejectionReason
    {
        $whole = $this->numberAndFinish($piece, $set);
        if (\is_array($whole)) {
            return [$whole[0], $whole[1], 1];
        }

        $trailing = 1 === preg_match(self::TRAILING_QUANTITY, $piece, $m) ? [$this->numberAndFinish($m[1], $set), (int) $m[2]] : null;
        $leading = 1 === preg_match(self::LEADING_QUANTITY, $piece, $m) ? [$this->numberAndFinish($m[2], $set), (int) $m[1]] : null;
        $trailingOk = null !== $trailing && \is_array($trailing[0]);
        $leadingOk = null !== $leading && \is_array($leading[0]);

        if ($trailingOk && $leadingOk && 1 === preg_match(self::GLUED_LEADING_QUANTITY, $piece)) {
            $trailingOk = false;
        }
        if ($trailingOk) {
            return [$trailing[0][0], $trailing[0][1], $trailing[1]];
        }
        if ($leadingOk) {
            return [$leading[0][0], $leading[0][1], $leading[1]];
        }

        foreach ([$whole, $trailing[0] ?? null, $leading[0] ?? null] as $failure) {
            if ($failure instanceof RejectionReason && RejectionReason::UnknownNumber !== $failure) {
                return $failure;
            }
        }

        return RejectionReason::UnknownNumber;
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
