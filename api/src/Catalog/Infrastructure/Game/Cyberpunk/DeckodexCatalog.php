<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Cyberpunk;

use App\Catalog\Domain\Exception\InvalidSourceData;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourcePrinting;
use App\Catalog\Domain\Port\SourceSet;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The Cyberpunk TCG catalogue as Deckodex describes it, read from a whole GET cyberpunk/cards response (and its
 * GET cyberpunk/sets response for the set list). Pure: it never fetches anything.
 *
 * Each print of a Deckodex card is a version (rarity, finish) of one card per number in the print's set. A Beta
 * print (set name ending with "(Beta)") whose number is taken in its set by a normal print of another Deckodex card
 * has a numbering of its own: it becomes the card "B" + number. That rule depends on what Deckodex lists at the time of
 * the sync, not on the card id label ("MS01-004_preb-002" becomes B002 while "MS01-001_preb-001" stays the Beta of 001,
 * with the same "preb" label): if Deckodex later adds or removes the normal print holding that number, the Beta moves
 * between the card "002" and the card "B002" at the next sync (spec 2026-12-30-cyberpunk-design §7, risk 10). Odd entries are skipped with a warning, never failing
 * the whole list: a print without set, a card without name, a second print of the same version.
 *
 * It holds plain data only (no service, the logger is an argument): DeckodexSource keeps it in a cache pool.
 */
final readonly class DeckodexCatalog
{
    private const GAME = 'cyberpunk';
    private const BETA = '/\(Beta\)\s*$/i';
    private const BETA_SUFFIX = '/\s*\(Beta\)\s*$/i';

    /**
     * @param array<string, list<SourceCard>>                            $cardsBySet  set code => cards, in source order
     * @param array<string, array{name: string, prefixes: list<string>}> $printedSets set code => name of its first print (without "(Beta)") and prefixes of the card numbers printed in it
     * @param array<string, string|null>                                 $imageUrls   print card id => image URL as given
     */
    private function __construct(
        private array $cardsBySet,
        private array $printedSets,
        private array $imageUrls,
    ) {
    }

    /**
     * @param array<mixed> $cardsPayload a decoded GET cyberpunk/cards response
     *
     * @throws InvalidSourceData when the payload is not a card list of the game
     */
    public static function fromCards(array $cardsPayload, CyberpunkRules $rules, LoggerInterface $logger = new NullLogger()): self
    {
        $cards = self::listOf($cardsPayload, 'cards');

        // Every kept print, then which card numbers take each number of each set with a normal print.
        $prints = [];
        $imageUrls = [];
        $normalTakers = [];
        foreach ($cards as $card) {
            $cardNumber = \is_array($card) ? $card['cardNumber'] ?? null : null;
            if (!\is_array($card) || !\is_string($cardNumber) || '' === $cardNumber) {
                $logger->warning('Deckodex card skipped: no card number.');
                continue;
            }
            $name = $rules->normalizeName(\is_string($card['name'] ?? null) ? $card['name'] : '');
            if ('' === $name) {
                $logger->warning('Deckodex card {card} skipped: no name.', ['card' => $cardNumber]);
                continue;
            }

            foreach (\is_array($card['prints'] ?? null) ? $card['prints'] : [] as $print) {
                $cardId = \is_array($print) ? $print['cardId'] ?? null : null;
                if (!\is_array($print) || !\is_string($cardId) || '' === $cardId) {
                    $logger->warning('Deckodex print of {card} skipped: no card id.', ['card' => $cardNumber]);
                    continue;
                }
                $imageUrls[$cardId] = \is_string($print['imageUrl'] ?? null) ? $print['imageUrl'] : null;

                $setCode = $print['setCode'] ?? null;
                if (!\is_string($setCode) || '' === $setCode) {
                    $logger->warning('Deckodex print {print} skipped: no set code.', ['print' => $cardId]);
                    continue;
                }
                $setName = \is_string($print['setName'] ?? null) ? $print['setName'] : '';
                $beta = 1 === preg_match(self::BETA, $setName);
                $number = $rules->numberFromSourceCode($cardId);
                if (!$beta) {
                    $normalTakers[$setCode][$number][$cardNumber] = true;
                }

                $prints[] = [
                    'card' => $card,
                    'cardNumber' => $cardNumber,
                    'name' => $name,
                    'cardId' => $cardId,
                    'setCode' => $setCode,
                    'setName' => $setName,
                    'rarity' => \is_string($print['rarity'] ?? null) ? trim($print['rarity']) : '',
                    'finish' => $beta ? Finish::Beta : Finish::Normal,
                    'number' => $number,
                ];
            }
        }

        /** @var array<string, array<string, array{card: array<mixed>, cardNumber: string, name: string, versions: array<string, array{cardId: string, printing: SourcePrinting}>}>> $bySet */
        $bySet = [];
        $printedSets = [];
        foreach ($prints as $p) {
            $set = $p['setCode'];
            $number = $p['number'];
            $takers = $normalTakers[$set][$number] ?? [];
            if (Finish::Beta === $p['finish'] && [] !== $takers && !isset($takers[$p['cardNumber']])) {
                $number = 'B'.$number;
            }

            $entry = $bySet[$set][$number] ?? ['card' => $p['card'], 'cardNumber' => $p['cardNumber'], 'name' => $p['name'], 'versions' => []];
            if ($entry['cardNumber'] !== $p['cardNumber'] || isset($entry['versions'][$p['finish']->value])) {
                $logger->warning('Deckodex print {print} skipped: {set} {number} {finish} is already given by {kept}.', [
                    'print' => $p['cardId'], 'set' => $set, 'number' => $number, 'finish' => $p['finish']->value,
                    'kept' => $entry['versions'][$p['finish']->value]['cardId'] ?? $entry['cardNumber'],
                ]);
                continue;
            }

            $rarity = $rules->rarityCodeFor($p['rarity']) ?? $rules->defaultRarity();
            $entry['versions'][$p['finish']->value] = [
                'cardId' => $p['cardId'],
                'printing' => new SourcePrinting($rarity, $p['finish'], '' === $p['rarity'] ? null : $p['rarity']),
            ];
            $bySet[$set][$number] = $entry;

            $printedSets[$set] ??= ['name' => trim((string) preg_replace(self::BETA_SUFFIX, '', $p['setName'])), 'prefixes' => []];
            $prefix = explode('-', $p['cardNumber'], 2)[0];
            if (!\in_array($prefix, $printedSets[$set]['prefixes'], true)) {
                $printedSets[$set]['prefixes'][] = $prefix;
            }
        }

        $cardsBySet = [];
        foreach ($bySet as $set => $numbers) {
            foreach ($numbers as $number => $entry) {
                // The normal version first; it gives the card its source id (and so its image).
                $versions = array_values(array_filter([
                    $entry['versions'][Finish::Normal->value] ?? null,
                    $entry['versions'][Finish::Beta->value] ?? null,
                ]));
                if ([] === $versions) {
                    continue;
                }
                $cardsBySet[$set][] = new SourceCard(
                    $versions[0]['cardId'],
                    (string) $number,
                    ['en' => $entry['name']],
                    $rules->attributesFrom($entry['card']),
                    array_map(static fn (array $v): SourcePrinting => $v['printing'], $versions),
                );
            }
        }

        return new self($cardsBySet, $printedSets, $imageUrls);
    }

    /**
     * The sets of the GET cyberpunk/sets response in its order, then every set only known from the prints (promos),
     * by ascending code. A promo set is dated by the earliest listed set whose code prefixes the number of a card
     * printed in it. Each set declares the number of cards it has, or the listed count when it has none.
     * An odd entry of the list (not an object, without code or name, or a code already listed) is skipped with a
     * warning; its prints, if any, still give a set derived from them.
     *
     * @param array<mixed> $setsPayload a decoded GET cyberpunk/sets response
     *
     * @return list<SourceSet>
     *
     * @throws InvalidSourceData when the payload is not a set list of the game (another game, or no list)
     */
    public function sets(array $setsPayload, LoggerInterface $logger = new NullLogger()): array
    {
        $sets = [];
        $dates = [];
        foreach (self::listOf($setsPayload, 'sets') as $set) {
            $code = \is_array($set) ? $set['code'] ?? null : null;
            $name = \is_array($set) ? $set['name'] ?? null : null;
            if (!\is_array($set) || !\is_string($code) || '' === $code || !\is_string($name) || '' === $name || \array_key_exists($code, $dates)) {
                $logger->warning('Deckodex set skipped: {set} has no code, no name or is listed twice.', ['set' => \is_string($code) ? $code : '?']);
                continue;
            }
            $date = \is_string($set['releaseDate'] ?? null) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $set['releaseDate']) : false;
            $dates[$code] = false === $date ? null : $date;
            $count = \count($this->cardsOf($code));

            $sets[] = new SourceSet($code, $name, $dates[$code], $count > 0 ? $count : (\is_int($set['cardCount'] ?? null) ? $set['cardCount'] : 0), $code);
        }

        $promos = array_diff_key($this->printedSets, $dates);
        ksort($promos, \SORT_STRING);
        foreach ($promos as $code => $printed) {
            $code = (string) $code;
            $known = array_filter(array_map(static fn (string $prefix): ?\DateTimeImmutable => $dates[$prefix] ?? null, $printed['prefixes']));
            $sets[] = new SourceSet($code, '' === $printed['name'] ? $code : $printed['name'], [] === $known ? null : min($known), \count($this->cardsOf($code)), $code);
        }

        return $sets;
    }

    /** @return list<SourceCard> one card per number of the set, in source order; none for an unknown set */
    public function cardsOf(string $setCode): array
    {
        return $this->cardsBySet[$setCode] ?? [];
    }

    /** The image URL of a print as Deckodex gives it, null when it gives none or the print is unknown. */
    public function imageUrlOf(string $cardId): ?string
    {
        return $this->imageUrls[$cardId] ?? null;
    }

    /**
     * @param array<mixed> $payload
     *
     * @return list<mixed>
     */
    private static function listOf(array $payload, string $key): array
    {
        $list = $payload[$key] ?? null;
        if (self::GAME !== ($payload['game'] ?? null) || !\is_array($list) || !array_is_list($list)) {
            throw new InvalidSourceData();
        }

        return $list;
    }
}
