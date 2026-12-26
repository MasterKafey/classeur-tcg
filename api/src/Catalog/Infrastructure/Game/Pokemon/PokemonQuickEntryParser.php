<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Pokemon;

use App\Catalog\Domain\Finish;
use App\Catalog\Domain\QuickEntry\QuickEntryLine;
use App\Catalog\Domain\QuickEntry\QuickEntryParse;
use App\Catalog\Domain\QuickEntry\QuickEntryRejection;
use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Domain\QuickEntry\RejectionReason;

/**
 * Reads quick-entry text such as "003*2 + 2 pb + tg01 r": a collector number (leading zeros and case free), an
 * optional finish (r, h, pb, mb, c or the full word) and an optional quantity. The base finish is the default.
 */
final class PokemonQuickEntryParser
{
    /** Separators of the pieces, those of Magic. */
    public const SEPARATORS = '/[+\n,;]/u';
    private const TRAILING_QUANTITY = '/^(.*?)\s*[*x×]\s*(\d+)$/u';
    private const TRAILING_WORD = '/^(.+?)\s*([a-z]+)$/u';
    private const FINISHES = [
        'r' => Finish::Reverse, 'reverse' => Finish::Reverse,
        'h' => Finish::Holo, 'holo' => Finish::Holo,
        'pb' => Finish::Pokeball, 'pokeball' => Finish::Pokeball,
        'mb' => Finish::Masterball, 'masterball' => Finish::Masterball,
        'c' => Finish::Cosmos, 'cosmos' => Finish::Cosmos,
    ];
    /** Most leading zeros a typed number is padded with when looked up. */
    private const MAX_PADDING = 6;

    public function parse(string $text, QuickEntrySet $set): QuickEntryParse
    {
        $lines = [];
        $rejected = [];

        foreach ((array) preg_split(self::SEPARATORS, mb_scrub($text, 'UTF-8')) as $piece) {
            $token = trim((string) $piece);
            if ('' === $token) {
                continue;
            }

            $lower = mb_strtolower($token);
            $quantity = 1;
            $read = $this->numberAndFinish($lower, $set);
            if (!\is_array($read) && 1 === preg_match(self::TRAILING_QUANTITY, $lower, $m)) {
                $quantity = (int) $m[2];
                $read = $this->numberAndFinish($m[1], $set);
            }
            if ($read instanceof RejectionReason) {
                $rejected[] = new QuickEntryRejection($token, $read);
                continue;
            }
            [$number, $typedFinish] = $read;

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
                if (!\in_array($typedFinish, $finishes, true)) {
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
     * A number alone is read as a number before any finish is looked for.
     *
     * @return array{string, ?Finish}|RejectionReason
     */
    private function numberAndFinish(string $rest, QuickEntrySet $set): array|RejectionReason
    {
        $rest = trim($rest);
        $number = $this->numberMatching($rest, $set);
        if (null !== $number) {
            return [$number, null];
        }
        if (1 === preg_match(self::TRAILING_WORD, $rest, $m)) {
            $number = $this->numberMatching($m[1], $set);
            if (null !== $number) {
                $finish = self::FINISHES[$m[2]] ?? null;

                return null === $finish ? RejectionReason::UnknownFinish : [$number, $finish];
            }
        }

        return RejectionReason::UnknownNumber;
    }

    /** The set's own spelling of a typed number, whatever its case and leading zeros ("1" -> "001", "tg01" -> "TG01"). */
    private function numberMatching(string $typed, QuickEntrySet $set): ?string
    {
        if ('' === $typed) {
            return null;
        }
        $stripped = ltrim($typed, '0');
        $stripped = '' === $stripped ? '0' : $stripped;
        $candidates = [$typed, $stripped];
        for ($zeros = 1; $zeros <= self::MAX_PADDING; ++$zeros) {
            $candidates[] = str_repeat('0', $zeros).$stripped;
        }
        foreach ($candidates as $candidate) {
            $number = $set->numberMatching($candidate);
            if (null !== $number) {
                return $number;
            }
        }

        return null;
    }
}
