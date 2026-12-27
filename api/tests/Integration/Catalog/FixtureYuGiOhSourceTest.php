<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourcePrinting;
use App\Catalog\Infrastructure\Game\YuGiOh\FixtureYuGiOhSource;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;
use PHPUnit\Framework\TestCase;

final class FixtureYuGiOhSourceTest extends TestCase
{
    private function source(): FixtureYuGiOhSource
    {
        return new FixtureYuGiOhSource(__DIR__.'/../../../fixtures/catalog/yugioh', new YuGiOhRules());
    }

    public function test_fixture_source_lists_demo1_and_demo2(): void
    {
        $sets = $this->source()->listSets();

        self::assertCount(2, $sets);
        self::assertSame(['DEMO1', 'DEMO2'], [$sets[0]->code, $sets[1]->code]);
        self::assertSame([12, 6], [$sets[0]->declaredCardCount, $sets[1]->declaredCardCount]);
        self::assertSame('DEMO1', $sets[0]->sourceRef);
        self::assertNotNull($sets[0]->releaseDate);
    }

    public function test_fixture_sets_hold_their_declared_cards(): void
    {
        $source = $this->source();

        foreach ($source->listSets() as $set) {
            $cards = $source->fetchSet($set, $set->code);

            self::assertCount($set->declaredCardCount, $cards, $set->code);
            $numbers = array_map(static fn (SourceCard $c): string => $c->number, $cards);
            self::assertSame(array_unique($numbers), $numbers, 'numbers are unique');
            foreach ($cards as $card) {
                self::assertNotSame('', $card->names['en'] ?? '');
                self::assertArrayHasKey('family', $card->attributes);
            }
        }
    }

    public function test_fixture_cards_carry_rarities_and_french_names(): void
    {
        $cards = $this->source()->fetchSet('DEMO1', 'DEMO1');

        self::assertSame('001', $cards[0]->number);
        self::assertArrayHasKey('fr', $cards[0]->names);
        $rarities = array_merge(...array_map(
            static fn (SourceCard $c): array => array_map(static fn (SourcePrinting $p): string => $p->rarity->toString(), $c->printings),
            $cards,
        ));
        self::assertContains('C', $rarities);
        self::assertContains('UR', $rarities);
    }

    public function test_unknown_or_unsafe_code_returns_no_card(): void
    {
        self::assertSame([], $this->source()->fetchSet('NOPE', 'NOPE'));
        self::assertSame([], $this->source()->fetchSet('../cardsets', '../cardsets'));
    }

    public function test_image_url_is_the_synthetic_placeholder(): void
    {
        $url = $this->source()->imageUrl('900001');

        self::assertStringStartsWith('file://', $url);
        self::assertStringEndsWith('/placeholder.jpg', $url);
        $bytes = (string) file_get_contents($url);
        self::assertSame("\xFF\xD8", substr($bytes, 0, 2), 'a JPEG');
        self::assertLessThan(5000, \strlen($bytes), 'a tiny synthetic image');
    }

    public function test_set_references_are_not_stable(): void
    {
        self::assertFalse($this->source()->hasStableSetRefs(), 'it stands for YGOPRODeck, whose references are set names');
    }
}
