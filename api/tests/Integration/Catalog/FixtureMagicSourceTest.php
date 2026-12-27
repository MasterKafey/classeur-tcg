<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Domain\Finish;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourcePrinting;
use App\Catalog\Infrastructure\Game\Magic\FixtureMagicSource;
use App\Catalog\Infrastructure\Game\Magic\MagicRules;
use App\Catalog\Infrastructure\Game\Magic\ScryfallCardMapper;
use PHPUnit\Framework\TestCase;

final class FixtureMagicSourceTest extends TestCase
{
    private function source(): FixtureMagicSource
    {
        return new FixtureMagicSource(__DIR__.'/../../../fixtures/catalog/magic', $rules = new MagicRules(), new ScryfallCardMapper($rules));
    }

    /** @return array<array-key, SourceCard> */
    private function cards(): array
    {
        $cards = [];
        foreach ($this->source()->fetchSet('DMG1', 'DMG1') as $card) {
            $cards[$card->number] = $card;
        }

        return $cards;
    }

    /** @return list<Finish> */
    private static function finishes(SourceCard $card): array
    {
        return array_map(static fn (SourcePrinting $p): Finish => $p->finish, $card->printings);
    }

    public function test_lists_the_demo_set(): void
    {
        $sets = $this->source()->listSets();

        self::assertCount(1, $sets);
        self::assertSame('DMG1', $sets[0]->code);
        self::assertSame('Démo Magic', $sets[0]->name);
        self::assertSame(8, $sets[0]->declaredCardCount);
        self::assertSame('DMG1', $sets[0]->sourceRef);
        self::assertNotNull($sets[0]->releaseDate);
    }

    public function test_the_set_holds_eight_cards_with_french_names_and_cardmarket_ids(): void
    {
        $cards = $this->cards();

        self::assertSame(['1', '2', '3', '4', '5a', '5b', '7★', '8'], array_map(strval(...), array_keys($cards)));
        foreach ($cards as $card) {
            self::assertNotSame('', $card->names['en'] ?? '');
            self::assertNotSame('', $card->names['fr'] ?? '');
            self::assertArrayHasKey('family', $card->attributes);
        }
        self::assertSame(range(1990001, 1990008), array_values(array_map(static fn (SourceCard $c): ?int => $c->cardmarketId, $cards)));
    }

    public function test_printings_follow_the_finishes_and_rarities(): void
    {
        $cards = $this->cards();

        self::assertSame([Finish::Foil], self::finishes($cards['3']));
        self::assertSame([Finish::Normal, Finish::Foil, Finish::Etched], self::finishes($cards['4']));
        self::assertSame('M', $cards['4']->printings[0]->rarity->toString());
        self::assertSame([Finish::Normal], self::finishes($cards['5a']));
        self::assertSame('Day Side // Night Side', $cards['8']->names['en']);
        self::assertSame('Côté jour // Côté nuit', $cards['8']->names['fr']);
    }

    public function test_unknown_or_unsafe_code_returns_no_card(): void
    {
        self::assertSame([], $this->source()->fetchSet('NOPE', 'NOPE'));
        self::assertSame([], $this->source()->fetchSet('../sets', '../sets'));
    }

    public function test_image_url_is_the_synthetic_placeholder(): void
    {
        $url = $this->source()->imageUrl('dmg1-1');

        self::assertStringStartsWith('file://', $url);
        self::assertStringEndsWith('/placeholder.jpg', $url);
        self::assertSame("\xFF\xD8", substr((string) file_get_contents($url), 0, 2), 'a JPEG');
    }

    public function test_set_references_are_stable(): void
    {
        self::assertTrue($this->source()->hasStableSetRefs(), 'it stands for Scryfall');
    }
}
