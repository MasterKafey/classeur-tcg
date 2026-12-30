<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\SetId;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;

/**
 * The content YgoProDeckSource stored before 821ef56 (its buildCards then): the region letter was dropped from
 * every number and the first card met on a number kept it, so that LOB-E003 put Dark Magician on 003 and a card
 * with two numbers (LOB-007 and LOB-E005: Celtic Guardian) got two rows. Rebuilt from a recorded cardinfo excerpt,
 * to seed a database as production holds it.
 */
final class OldYgoProDeckNumbering
{
    /**
     * @param list<array<mixed>> $data cardinfo entries, in the order of the source
     *
     * @return list<Card> with their printings
     */
    public static function cards(array $data, string $code, SetId $setId): array
    {
        $rules = new YuGiOhRules();
        /** @var array<string, array{id: string, name: string, rarities: array<string, true>}> $cards */
        $cards = [];
        foreach ($data as $card) {
            $id = \is_int($card['id'] ?? null) ? (string) $card['id'] : '';
            $name = \is_string($card['name'] ?? null) ? $card['name'] : '';
            foreach (\is_array($card['card_sets'] ?? null) ? $card['card_sets'] : [] as $entry) {
                \assert(\is_array($entry) && \is_string($entry['set_code']) && \is_string($entry['set_rarity']));
                if (!str_starts_with($entry['set_code'], $code.'-')) {
                    continue;
                }
                $number = $rules->numberFromSourceCode($entry['set_code']);
                if (isset($cards[$number]) && $cards[$number]['id'] !== $id) {
                    continue;
                }
                $cards[$number] ??= ['id' => $id, 'name' => $name, 'rarities' => []];
                $rarity = $rules->rarityCodeFor($entry['set_rarity']);
                if (null !== $rarity) {
                    $cards[$number]['rarities'][$rarity->toString()] = true;
                }
            }
        }

        $result = [];
        foreach ($cards as $number => $entry) {
            $card = Card::create(CardId::generate(), $setId, (string) $number, LocalizedNames::fromArray(['en' => $entry['name']]), [], $entry['id']);
            foreach (array_keys($entry['rarities']) as $rarity) {
                $card->addPrinting(RarityCode::fromString((string) $rarity), Finish::Normal);
            }
            $result[] = $card;
        }

        return $result;
    }
}
