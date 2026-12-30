<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Domain\QuickEntry\QuickEntryLine;
use App\Catalog\Domain\QuickEntry\QuickEntryParse;
use App\Catalog\Domain\QuickEntry\QuickEntryRejection;
use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Domain\QuickEntry\RejectionReason;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;

/**
 * Reads quick-entry text such as "034*2+1sr+003 extend art", the syntax of the former site. A number may also be
 * typed as printed on the card, with its code: "LOB-EN034", or "LDD-F002" on a French card of LOB, read through the
 * verified French numbering of the set (see QuickEntrySet::numberOfPrintedCode()).
 */
final class YuGiOhQuickEntryParser
{
    /** Separators of the pieces. */
    public const SEPARATORS = '/[+\n,;]/u';
    /** Deck numbers with a letter (A01, Y12): only when the set has that number. */
    private const LETTER_NUMBER = '/^([a-zA-Z]\d{2,3})\s*(.*)$/su';
    private const NUMBER = '/^(\d{3})\s*(.*)$/su';
    /** A number printed with its code: "LDD-F001", "LOB-EN001", "SDK-001". */
    private const PRINTED_CODE = '/^([a-zA-Z0-9]{2,8})-([a-zA-Z]{0,2})(\d{3})(?!\d)\s*(.*)$/su';
    /** "1sr" after another piece: a quantity and a rarity of the previous number. */
    private const SAME_CARD = '/^(\d{1,2})\s*([a-zA-Z].*)$/su';
    private const QUANTITY = '/[*x×]\s*(\d+)/iu';
    private const LEADING_QUANTITY = '/^\s*(\d+)\b/u';
    /** "2sr" after a number: digits glued to letters, then what follows them. */
    private const GLUED_QUANTITY = '/^\s*(\d+)(?=([a-zA-Z].*)$)/su';

    public function parse(string $text, QuickEntrySet $set): QuickEntryParse
    {
        $rarities = $this->byDescendingOrder($set->rarities);
        $lines = [];
        $rejected = [];
        $previous = null;

        foreach ((array) preg_split(self::SEPARATORS, mb_scrub($text, 'UTF-8')) as $piece) {
            $token = trim((string) $piece);
            if ('' === $token) {
                continue;
            }

            $quantity = null;
            if (1 === preg_match(self::PRINTED_CODE, $token, $m)) {
                $printed = $set->numberOfPrintedCode($m[1], $m[2], $m[3]);
                if (!\is_string($printed)) {
                    $rejected[] = new QuickEntryRejection($token, $printed ?? RejectionReason::UnknownNumber);
                    continue;
                }
                [$number, $rest] = [$printed, $m[4]];
            } elseif (1 === preg_match(self::LETTER_NUMBER, $token, $m) && $set->hasNumber(strtoupper($m[1]))) {
                [$number, $rest] = [strtoupper($m[1]), $m[2]];
            } elseif (1 === preg_match(self::NUMBER, $token, $m)) {
                [$number, $rest] = [$m[1], $m[2]];
            } elseif (null !== $previous && 1 === preg_match(self::SAME_CARD, $token, $m)) {
                [$number, $rest, $quantity] = [$previous, $m[2], (int) $m[1]];
            } else {
                $rejected[] = new QuickEntryRejection($token, RejectionReason::UnknownNumber);
                continue;
            }

            if (!$set->hasNumber($number)) {
                $rejected[] = new QuickEntryRejection($token, RejectionReason::UnknownNumber);
                continue;
            }

            // The number is known to the set: "1sr" in the next piece refers to it, whatever becomes of this one.
            $previous = $number;

            if (null === $quantity) {
                [$quantity, $rest] = $this->quantity($rest, $rarities);
            }
            if ($quantity < QuickEntryLine::MIN_QUANTITY || $quantity > QuickEntryLine::MAX_QUANTITY) {
                $rejected[] = new QuickEntryRejection($token, RejectionReason::InvalidQuantity);
                continue;
            }

            $versions = $set->raritiesOf($number);
            $wanted = $this->wanted($rest);
            $rarity = '' === $wanted ? ($versions[0] ?? null) : $this->rarity($wanted, $rarities);
            if (null === $rarity) {
                $rejected[] = new QuickEntryRejection($token, RejectionReason::UnknownRarity);
                continue;
            }
            if ([] === array_filter($versions, static fn (RarityCode $version): bool => $version->equals($rarity))) {
                $rejected[] = new QuickEntryRejection($token, RejectionReason::RarityNotInCard);
                continue;
            }

            $lines[] = new QuickEntryLine($number, $rarity, $quantity, token: $token);
        }

        return new QuickEntryParse($lines, $rejected);
    }

    /**
     * The first "*3", "x3" or "×3" sets the quantity and leaves the text, else digits at its start ("002 2", "034 2sr").
     * Digits glued to letters are a quantity when what follows them is a rarity ("034 2ext", "034 25sr"), else they
     * stay in the text ("034 25th": the "25" alias).
     *
     * @param list<Rarity> $rarities sorted from the highest order
     *
     * @return array{int, string}
     */
    private function quantity(string $rest, array $rarities): array
    {
        if (1 === preg_match(self::QUANTITY, $rest, $m)) {
            return [(int) $m[1], (string) preg_replace(self::QUANTITY, ' ', $rest, 1)];
        }
        if (1 === preg_match(self::LEADING_QUANTITY, $rest, $m)) {
            return [(int) $m[1], (string) preg_replace(self::LEADING_QUANTITY, ' ', $rest, 1)];
        }
        if (1 === preg_match(self::GLUED_QUANTITY, $rest, $m) && null !== $this->rarity($this->wanted($m[2]), $rarities)) {
            return [(int) $m[1], (string) preg_replace(self::GLUED_QUANTITY, '', $rest, 1)];
        }

        return [1, $rest];
    }

    /** The rarity text compared with aliases and codes: lower case, without spaces. */
    private function wanted(string $rest): string
    {
        return (string) preg_replace('/\s+/u', '', mb_strtolower($rest));
    }

    /**
     * Aliases first, from the highest rarity down (an invalid expression is skipped), then a code.
     *
     * @param list<Rarity> $rarities sorted from the highest order
     */
    private function rarity(string $wanted, array $rarities): ?RarityCode
    {
        foreach ($rarities as $rarity) {
            if ('' !== $rarity->quickAliases && 1 === @preg_match("\x01".$rarity->quickAliases."\x01iu", $wanted)) {
                return $rarity->code;
            }
        }
        foreach ($rarities as $rarity) {
            if (mb_strtolower($rarity->code->toString()) === $wanted) {
                return $rarity->code;
            }
        }

        return null;
    }

    /**
     * @param list<Rarity> $rarities
     *
     * @return list<Rarity>
     */
    private function byDescendingOrder(array $rarities): array
    {
        usort($rarities, static fn (Rarity $a, Rarity $b): int => $b->sortOrder <=> $a->sortOrder);

        return $rarities;
    }
}
