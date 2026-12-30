<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game;

use App\Catalog\Domain\Finish;
use App\Catalog\Domain\QuickEntry\QuickEntryLine;
use App\Catalog\Domain\QuickEntry\QuickEntryParse;
use App\Catalog\Domain\QuickEntry\QuickEntryRejection;
use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Domain\QuickEntry\RejectionReason;

/**
 * Reads quick-entry text made of pieces such as "003*2" or "2 pb x3": a card number, an optional trailing finish
 * word and an optional trailing quantity. The whole piece is looked up as a number before any finish word is cut
 * off, so a number ending with a letter that is also a finish word ("5b") stays a number. Without a finish, the
 * normal one when the card has it, else its first.
 *
 * The finish words and the way a typed number is found in the set are the game's own.
 */
final readonly class NumberFirstQuickEntryParser
{
    /** Separators of the pieces, those of Magic. */
    public const SEPARATORS = '/[+\n,;]/u';
    private const TRAILING_QUANTITY = '/^(.*?)\s*[*x×]\s*(\d+)$/u';
    private const TRAILING_WORD = '/^(.+?)\s*([a-z]+)$/u';
    /** Most leading zeros a typed number is padded with when looked up. */
    private const MAX_PADDING = 6;

    /**
     * @param array<string, Finish>                          $finishes       lowercase word => finish
     * @param \Closure(string, QuickEntrySet): (string|null) $numberMatching the set's own spelling of a typed (lowercase, trimmed) number, null when none
     */
    public function __construct(
        private array $finishes,
        private \Closure $numberMatching,
    ) {
    }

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
     * The spellings a typed number may have in the set, whatever its leading zeros: as typed, without them, then
     * padded with one to six zeros ("1" -> "1", "01", "001"...).
     *
     * @return list<string>
     */
    public static function zeroPaddings(string $typed): array
    {
        $stripped = ltrim($typed, '0');
        $stripped = '' === $stripped ? '0' : $stripped;
        $candidates = [$typed, $stripped];
        for ($zeros = 1; $zeros <= self::MAX_PADDING; ++$zeros) {
            $candidates[] = str_repeat('0', $zeros).$stripped;
        }

        return array_values(array_unique($candidates));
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
            $number = $this->numberMatching(trim($m[1]), $set);
            if (null !== $number) {
                $finish = $this->finishes[$m[2]] ?? null;

                return null === $finish ? RejectionReason::UnknownFinish : [$number, $finish];
            }
        }

        return RejectionReason::UnknownNumber;
    }

    private function numberMatching(string $typed, QuickEntrySet $set): ?string
    {
        return '' === $typed ? null : ($this->numberMatching)($typed, $set);
    }
}
