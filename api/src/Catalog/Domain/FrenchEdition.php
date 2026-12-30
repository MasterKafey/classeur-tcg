<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

/**
 * The French edition of a set when it was printed with its own card list: the first European printings of Yu-Gi-Oh!
 * ("DDK-F012" is SDK-013; four cards of SDK are not in DDK). Read from the verified regional numbering of the set, under
 * the French code of the set ("DDK"), else its own code ("MRD-F001"); a French prefix of any other code is not taken.
 * Display data only: a card keeps its own number, and its identity, whatever its French number.
 */
final readonly class FrenchEdition
{
    private const LANGUAGE = 'F';

    /**
     * @param array<string, string> $numbers number of the set => French number ("F012")
     */
    private function __construct(
        private string $code,
        private array $numbers,
    ) {
    }

    /** Null when the set has no verified French numbering. */
    public static function of(string $setCode, RegionalCodes $codes, RegionalNumbering $numbering): ?self
    {
        $all = $numbering->toArray();
        foreach (array_filter([$codes->codeFor('fr'), mb_strtoupper($setCode)]) as $code) {
            $pairs = $all[$code.'-'.self::LANGUAGE] ?? null;
            if (null === $pairs) {
                continue;
            }
            $numbers = [];
            // Regional numbers come sorted: a card listed twice keeps its first French number.
            foreach ($pairs as $regional => $number) {
                $numbers[$number] ??= self::LANGUAGE.$regional;
            }

            return new self($code, $numbers);
        }

        return null;
    }

    /** The French code of the set, without the language letter ("DDK"). */
    public function code(): string
    {
        return $this->code;
    }

    /** The French number of a card of the set, as printed after the code ("F012"); null when the card is not in it. */
    public function numberOf(string $setNumber): ?string
    {
        return $this->numbers[$setNumber] ?? null;
    }

    /** The full printed code of a card in the French edition ("DDK-F012"); null when the card is not in it. */
    public function printedCodeOf(string $setNumber): ?string
    {
        $number = $this->numberOf($setNumber);

        return null === $number ? null : $this->code.'-'.$number;
    }

    /** @return array<string, string> number of the set => French number */
    public function numbers(): array
    {
        return $this->numbers;
    }
}
