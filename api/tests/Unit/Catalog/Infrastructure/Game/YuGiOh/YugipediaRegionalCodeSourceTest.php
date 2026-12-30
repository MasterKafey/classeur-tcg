<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;
use App\Catalog\Infrastructure\Game\YuGiOh\YugipediaPages;
use App\Catalog\Infrastructure\Game\YuGiOh\YugipediaRegionalCodeSource;
use App\Tests\Catalog\Yugipedia\FakeYugipedia;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * Against the recorded excerpts of Yugipedia (tests/Fixtures/yugipedia, 2026-12-30): the set pages of LOB, SDK and
 * SDY, and their French and North American card lists.
 */
final class YugipediaRegionalCodeSourceTest extends TestCase
{
    private FakeYugipedia $wiki;

    protected function setUp(): void
    {
        $this->wiki = FakeYugipedia::withFixtures();
    }

    private function source(): YugipediaRegionalCodeSource
    {
        return new YugipediaRegionalCodeSource(new YugipediaPages($this->wiki->client(), new ArrayAdapter()), new YuGiOhRules());
    }

    public function test_reads_the_regional_prefixes_of_the_infobox_without_their_language_letter(): void
    {
        $found = $this->source()->find([
            'LOB' => 'Legend of Blue Eyes White Dragon',
            'SDK' => 'Starter Deck: Kaiba',
            'SDY' => 'Starter Deck: Yugi',
        ]);

        self::assertSame(['LOB', 'SDK', 'SDY'], array_keys($found));
        self::assertSame(['fr' => 'LDD', 'de' => 'LOB', 'it' => 'LDD', 'es' => 'LDD', 'pt' => 'LDB', 'eu' => 'LOB'], $found['LOB']->codes->toArray());
        self::assertSame('DDK', $found['SDK']->codes->codeFor('fr'));
        self::assertSame('MIK', $found['SDK']->codes->codeFor('it'));
        self::assertSame('DDY', $found['SDY']->codes->codeFor('fr'));
        self::assertSame('BIY', $found['SDY']->codes->codeFor('es'));
    }

    public function test_maps_each_french_number_to_the_english_number_of_the_same_card(): void
    {
        $found = $this->source()->find(['LOB' => 'Legend of Blue Eyes White Dragon', 'SDK' => 'Starter Deck: Kaiba', 'SDY' => 'Starter Deck: Yugi']);

        $lob = $found['LOB']->numbering;
        self::assertSame('001', $lob->numberFor('LDD-F', '001'), 'Blue-Eyes White Dragon');
        self::assertSame('004', $lob->numberFor('LDD-F', '002'), 'Skull Servant');
        self::assertSame('000', $lob->numberFor('LDD-F', '000'), 'Tri-Horned Dragon');
        self::assertCount(103, $lob->toArray()['LDD-F']);

        self::assertSame('003', $found['SDK']->numbering->numberFor('DDK-F', '002'), 'Ryu-Kishin');
        self::assertSame('013', $found['SDK']->numbering->numberFor('DDK-F', '012'), 'Terra the Terrible');
        self::assertCount(46, $found['SDK']->numbering->toArray()['DDK-F']);
        self::assertSame('006', $found['SDY']->numbering->numberFor('DDY-F', '005'), 'Dark Magician');
        self::assertCount(46, $found['SDY']->numbering->toArray()['DDY-F']);
    }

    public function test_a_region_without_a_card_list_gets_no_numbering(): void
    {
        $found = $this->source()->find(['LOB' => 'Legend of Blue Eyes White Dragon']);

        self::assertSame(['LDD-F'], array_keys($found['LOB']->numbering->toArray()), 'only the French list is recorded');
        self::assertFalse($found['LOB']->numbering->has('LDD-I'));
    }

    public function test_reads_the_card_lists_only_for_the_prefixes_with_a_language_letter_and_in_batches(): void
    {
        $this->source()->find(['LOB' => 'Legend of Blue Eyes White Dragon', 'SDK' => 'Starter Deck: Kaiba']);

        self::assertCount(2, $this->wiki->requests, 'one request for the set pages, one for all the card lists');
        $lists = $this->wiki->requests[1];
        self::assertContains('Set Card Lists:Legend of Blue Eyes White Dragon (TCG-FR)', $lists);
        self::assertContains('Set Card Lists:Legend of Blue Eyes White Dragon (TCG-DE)', $lists);
        self::assertContains('Set Card Lists:Legend of Blue Eyes White Dragon (TCG-EU)', $lists);
        self::assertContains('Set Card Lists:Legend of Blue Eyes White Dragon (TCG-NA)', $lists);
        self::assertContains('Set Card Lists:Legend of Blue Eyes White Dragon (TCG-EN)', $lists);
        self::assertContains('Set Card Lists:Starter Deck: Kaiba (TCG-SP)', $lists);
    }

    public function test_a_name_that_is_not_a_page_title_is_found_by_its_code_through_a_redirect(): void
    {
        $this->wiki->redirects['SDK'] = 'Starter Deck: Kaiba';

        $found = $this->source()->find(['SDK' => 'Starter Deck Kaiba (Reprint)']);

        self::assertSame('DDK', $found['SDK']->codes->codeFor('fr'));
        self::assertSame(['Starter Deck Kaiba (Reprint)'], $this->wiki->requests[0]);
        self::assertSame(['SDK'], $this->wiki->requests[1]);
    }

    public function test_a_page_of_another_set_is_not_taken(): void
    {
        $found = $this->source()->find(['XYZ' => 'Starter Deck: Yugi', 'SDK' => 'Starter Deck: Kaiba']);

        self::assertSame(['SDK'], array_keys($found), 'the page of SDY has no XYZ prefix, and no page is titled XYZ');
    }

    public function test_a_card_listed_twice_in_english_is_not_mapped(): void
    {
        $this->wiki->pages['Set Card Lists:Starter Deck: Kaiba (TCG-NA)'] .= "\nSDK-051; Ryu-Kishin; Common\n";

        $found = $this->source()->find(['SDK' => 'Starter Deck: Kaiba']);

        self::assertNull($found['SDK']->numbering->numberFor('DDK-F', '002'), 'Ryu-Kishin has two English numbers');
        self::assertSame('001', $found['SDK']->numbering->numberFor('DDK-F', '001'));
    }

    public function test_names_are_compared_ignoring_case_and_punctuation(): void
    {
        $this->wiki->pages['Set Card Lists:Starter Deck: Kaiba (TCG-FR)'] = str_replace('DDK-F002; Ryu-Kishin', 'DDK-F002; RYU KISHIN', $this->wiki->pages['Set Card Lists:Starter Deck: Kaiba (TCG-FR)']);

        $found = $this->source()->find(['SDK' => 'Starter Deck: Kaiba']);

        self::assertSame('003', $found['SDK']->numbering->numberFor('DDK-F', '002'));
    }

    public function test_a_card_spelled_differently_in_the_french_list_is_still_the_same_card(): void
    {
        $found = $this->source()->find(['LOB' => 'Legend of Blue Eyes White Dragon']);

        self::assertSame('112', $found['LOB']->numbering->numberFor('LDD-F', '090'), '"Steel Ogre Grotto #1" is NA "Steel Ogre Grotto 1"');
        self::assertSame([], $found['LOB']->unmatched, 'every French card of LOB has its English counterpart');
    }

    public function test_a_french_card_without_an_english_counterpart_is_reported_not_invented(): void
    {
        $this->wiki->pages['Set Card Lists:Starter Deck: Kaiba (TCG-FR)'] .= "\nDDK-F047; Carte Seulement Française; Common\n";

        $found = $this->source()->find(['SDK' => 'Starter Deck: Kaiba']);

        self::assertNull($found['SDK']->numbering->numberFor('DDK-F', '047'));
        self::assertSame(['DDK-F' => ['DDK-F047 Carte Seulement Française']], $found['SDK']->unmatched);
        self::assertCount(46, $found['SDK']->numbering->toArray()['DDK-F']);
    }

    public function test_a_french_card_of_the_european_printing_only_maps_to_its_european_number(): void
    {
        // Magic Ruler: the European printing has cards North America never had in the set (MRL-E104... Mammoth
        // Graveyard), and a European card under a number North America uses for another card (MRL-E103 Beaver Warrior,
        // kept as "E103" by the catalogue).
        $this->wiki->pages['Set Card Lists:Legend of Blue Eyes White Dragon (TCG-FR)'] .= "\nLDD-F200; Euro Only Card; Common\nLDD-F201; Other Euro Card; Common\nLDD-F202; Nowhere Card; Common\n";
        $this->wiki->pages['Set Card Lists:Legend of Blue Eyes White Dragon (TCG-EU)'] = "{{Set list|region=EU|\nLOB-E001; Blue-Eyes White Dragon; Ultra Rare\nLOB-E127; Euro Only Card; Common\nLOB-E100; Other Euro Card; Common\n}}";

        $found = $this->source()->find(['LOB' => 'Legend of Blue Eyes White Dragon']);

        $lob = $found['LOB']->numbering;
        self::assertSame('127', $lob->numberFor('LDD-F', '200'), 'a number North America does not use');
        self::assertSame('E100', $lob->numberFor('LDD-F', '201'), 'LOB-100 is another card in North America');
        self::assertSame('001', $lob->numberFor('LDD-F', '001'), 'North America first');
        self::assertSame(['LDD-F' => ['LDD-F202 Nowhere Card']], $found['LOB']->unmatched);
    }

    public function test_nothing_to_find_asks_nothing(): void
    {
        self::assertSame([], $this->source()->find([]));
        self::assertSame([], $this->wiki->requests);
    }

    public function test_a_modern_set_with_one_prefix_is_found_and_has_no_regional_code(): void
    {
        $this->wiki->pages['Galactic Overlord'] = "{{Infobox set\n| en_name = Galactic Overlord\n| prefix          = GAOV\n| type = [[Booster Pack]]\n}}";

        $found = $this->source()->find(['GAOV' => 'Galactic Overlord']);

        self::assertSame(['GAOV'], array_keys($found));
        self::assertTrue($found['GAOV']->codes->isEmpty());
        self::assertCount(1, $this->wiki->requests, 'no card list for a set without a European prefix');
    }
}
