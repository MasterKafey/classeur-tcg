<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Pokemon;

use App\Catalog\Domain\Finish;

/**
 * Maps the versions of a TCGdex card (Normal, Holo, Reverse, each with an optional foil pattern) to finishes of the
 * catalogue. Shared by the TCGdex source and the demonstration files, which copy its format.
 */
final class PokemonVariants
{
    /**
     * A Holo without pattern is the card's base printing when the card has no Normal version, else a distinct
     * finish. A Normal or Holo with an unknown pattern (the gold Holo of the Hyper rares) is the base printing when the
     * card has neither a plain Normal nor a plain Holo; only the first such entry, the next ones being ignored. Other
     * combinations are ignored; a finish seen twice keeps its first entry.
     *
     * @param list<array{type: string, foil?: ?string, cardmarket?: ?int}> $variants
     * @param (\Closure(string, ?string): void)|null                       $onSkipped called with the type and the foil of each ignored combination
     *
     * @return list<array{finish: Finish, cardmarketId: ?int}>
     */
    public static function finishesOf(array $variants, ?\Closure $onSkipped = null): array
    {
        $hasNormal = false;
        $hasPlainBase = false;
        foreach ($variants as $variant) {
            $type = self::key($variant['type']);
            $hasNormal = $hasNormal || 'normal' === $type;
            $plain = !isset($variant['foil']) || '' === self::key($variant['foil']);
            $hasPlainBase = $hasPlainBase || ($plain && \in_array($type, ['normal', 'holo'], true));
        }

        $result = [];
        $baseTaken = false;
        foreach ($variants as $variant) {
            $type = self::key($variant['type']);
            $foil = isset($variant['foil']) ? self::key($variant['foil']) : '';
            $finish = match ([$type, $foil]) {
                ['normal', ''] => Finish::Normal,
                ['holo', ''] => $hasNormal ? Finish::Holo : Finish::Normal,
                ['reverse', ''] => Finish::Reverse,
                ['reverse', 'pokeball'] => Finish::Pokeball,
                ['reverse', 'masterball'] => Finish::Masterball,
                ['holo', 'cosmos'] => Finish::Cosmos,
                default => null,
            };
            if (null === $finish && !$hasPlainBase && !$baseTaken && \in_array($type, ['normal', 'holo'], true)) {
                $finish = Finish::Normal;
                $baseTaken = true;
            }
            if (null === $finish) {
                if (null !== $onSkipped) {
                    $onSkipped($variant['type'], $variant['foil'] ?? null);
                }
                continue;
            }
            foreach ($result as $kept) {
                if ($kept['finish'] === $finish) {
                    continue 2;
                }
            }
            $result[] = ['finish' => $finish, 'cardmarketId' => $variant['cardmarket'] ?? null];
        }

        return $result;
    }

    /**
     * The versions as given, or one normal version without Cardmarket id when none is left: a card always keeps a
     * printing, so that its rarity is never lost.
     *
     * @param list<array{finish: Finish, cardmarketId: ?int}> $versions
     *
     * @return non-empty-list<array{finish: Finish, cardmarketId: ?int}>
     */
    public static function orBase(array $versions): array
    {
        return [] === $versions ? [['finish' => Finish::Normal, 'cardmarketId' => null]] : $versions;
    }

    /**
     * The versions of a card that has only the normal/holo/reverse flags, without Cardmarket ids.
     *
     * @param array{normal?: bool, holo?: bool, reverse?: bool} $flags
     *
     * @return list<array{finish: Finish, cardmarketId: null}>
     */
    public static function fromFlags(array $flags): array
    {
        $variants = [];
        foreach (['normal' => 'Normal', 'holo' => 'Holo', 'reverse' => 'Reverse'] as $flag => $type) {
            if (true === ($flags[$flag] ?? false)) {
                $variants[] = ['type' => $type];
            }
        }

        return array_map(
            static fn (array $r): array => ['finish' => $r['finish'], 'cardmarketId' => null],
            self::finishesOf($variants),
        );
    }

    /** "Pokéball" -> "pokeball": case, accents and spaces do not matter. */
    private static function key(string $text): string
    {
        $plain = strtr(mb_strtolower(trim($text)), ['é' => 'e', 'è' => 'e', 'ê' => 'e']);

        return str_replace([' ', '-', '_'], '', $plain);
    }
}
