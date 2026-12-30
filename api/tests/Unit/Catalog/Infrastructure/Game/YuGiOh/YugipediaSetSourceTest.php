<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Port\OnDemandSet;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourcePrinting;
use App\Catalog\Domain\SetOrigin;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;
use App\Catalog\Infrastructure\Game\YuGiOh\YugipediaPages;
use App\Catalog\Infrastructure\Game\YuGiOh\YugipediaSetSource;
use App\Tests\Catalog\Yugipedia\FakeYugipedia;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Against the recorded pages of fixtures/catalog/yugioh/yugipedia-sets.json (no network).
 */
final class YugipediaSetSourceTest extends TestCase
{
    private const SK2 = 'Set Card Lists:Structure Deck: Kaiba Volume 2 (OCG-JP)';
    private const TP1 = 'Set Card Lists:Token Pack Version 1.0 (TCG-EN)';
    private const TP2 = 'Set Card Lists:Token Pack Version 2.0 (TCG-EN)';
    private const VJUMP = 'Set Card Lists:V Jump Edition 2 Token Pack (OCG-JP)';
    private const BCTK = 'Set Card Lists:Battle City Tournament Kit (TCG-EN)';

    private FakeYugipedia $wiki;

    protected function setUp(): void
    {
        $this->wiki = FakeYugipedia::fromRecording(__DIR__.'/../../../../../../fixtures/catalog/yugioh/yugipedia-sets.json');
    }

    private function source(?string $placeholder = null): YugipediaSetSource
    {
        return new YugipediaSetSource(new YugipediaPages($this->wiki->client(), new ArrayAdapter()), new YuGiOhRules(), $placeholder);
    }

    public function test_a_code_redirecting_to_a_set_page_gives_that_set_and_its_preferred_card_list(): void
    {
        $found = $this->source()->lookUp('SK2');

        self::assertEquals([new OnDemandSet(self::SK2, 'Structure Deck: Kaiba Volume 2', 'Structure Deck: Kaiba Volume 2', 'SK2', 'JP', 57, new \DateTimeImmutable('2003-12-11'))], $found);
        self::assertSame(SetOrigin::Yugipedia, $this->source()->origin());
    }

    public function test_a_shared_code_gives_every_set_its_disambiguation_page_lists_in_few_requests(): void
    {
        $found = $this->source()->lookUp('tkn3');

        self::assertSame([self::VJUMP, self::TP1, self::TP2], array_map(static fn (OnDemandSet $set): string => $set->reference, $found));
        self::assertSame(['V Jump Edition 2 Token Pack', 'TKN3', 'JP', 3], [$found[0]->name, $found[0]->code, $found[0]->region, $found[0]->cardCount]);
        self::assertSame(['Token Pack Version 1.0', 'TKN3', 'EN', 7, '2008-08-18'], [$found[1]->name, $found[1]->code, $found[1]->region, $found[1]->cardCount, $found[1]->releaseDate?->format('Y-m-d')]);
        self::assertSame(9, $found[2]->cardCount);
        self::assertLessThanOrEqual(3, \count($this->wiki->requests), 'the query, the listed pages, their card lists');
    }

    public function test_the_sets_of_a_disambiguation_page_missing_on_the_wiki_are_left_out(): void
    {
        $found = $this->source()->lookUp('TKN4');

        self::assertEquals([new OnDemandSet(self::BCTK, 'Battle City Tournament Kit', 'Battle City Tournament Kit', 'TKN4', 'EN', 7, new \DateTimeImmutable('2014-01-01'))], $found);
    }

    public function test_a_page_name_a_link_or_a_card_list_name_the_same_set(): void
    {
        foreach (['Token Pack Version 1.0', 'https://yugipedia.com/wiki/Token_Pack_Version_1.0', self::TP1] as $query) {
            $found = $this->source()->lookUp($query);
            self::assertCount(1, $found, $query);
            self::assertSame(self::TP1, $found[0]->reference, $query);
        }
    }

    public function test_a_short_word_is_tried_as_a_code_and_as_typed_in_one_request(): void
    {
        // "Kuriboh" could be a code (KURIBOH) or a page name: both are asked.
        $this->wiki->redirects['Kaibav2'] = 'Structure Deck: Kaiba Volume 2';

        $found = $this->source()->lookUp('Kaibav2');

        self::assertSame([self::SK2], array_map(static fn (OnDemandSet $set): string => $set->reference, $found));
        self::assertContains('KAIBAV2', $this->wiki->requests[0]);
        self::assertContains('Kaibav2', $this->wiki->requests[0]);
    }

    public function test_a_page_that_is_no_set_finds_nothing(): void
    {
        self::assertSame([], $this->source()->lookUp('Lord of D.'));
        self::assertSame([], $this->source()->lookUp('Nothing at all'));
        self::assertSame([], $this->source()->lookUp('a|b'));
    }

    public function test_find_reads_a_reference_again_and_refuses_what_is_no_card_list_of_a_set(): void
    {
        $found = $this->source()->find(self::TP1);
        self::assertNotNull($found);
        self::assertSame(['Token Pack Version 1.0', 'TKN3', 7], [$found->name, $found->code, $found->cardCount]);

        self::assertNull($this->source()->find('Set Card Lists:Lord of D. (TCG-EN)'));
        $requests = \count($this->wiki->requests);
        self::assertNull($this->source()->find('Lord of D.'));
        self::assertNull($this->source()->find('Set Card Lists:Nowhere'));
        self::assertSame($requests, \count($this->wiki->requests), 'a malformed reference asks nothing');
    }

    public function test_the_cards_of_a_japanese_set_keep_their_number_names_rarities_and_page_as_source_id(): void
    {
        $cards = $this->byNumber($this->source()->fetchSet(self::SK2, 'SK2'));

        self::assertCount(57, $cards);
        $lord = $cards['014'];
        self::assertSame('Lord of D.', $lord->sourceCardId);
        self::assertSame(['en' => 'Lord of D.', 'fr' => 'Seigneur des D'], $lord->names);
        self::assertSame(['family' => 'monster', 'tags' => ['effect']], $lord->attributes);
        self::assertSame(['C'], $this->rarities($lord));
        self::assertSame('Common', $lord->printings[0]->sourceLabel);

        self::assertSame(['UR'], $this->rarities($cards['020']), 'SK2-020; Shrink; Ultra Rare; New');
        self::assertSame(['family' => 'spell', 'tags' => ['quick-play']], $cards['020']->attributes);
        self::assertSame(['family' => 'trap', 'tags' => ['normal']], $cards['040']->attributes, 'Crush Card Virus');
        self::assertSame(['family' => 'monster', 'tags' => ['normal']], $cards['001']->attributes, 'Blue-Eyes White Dragon');

        self::assertSame('Luster Dragon 2', $cards['008']->sourceCardId, 'the page of "Luster Dragon #2"');
        self::assertSame(['en' => 'Luster Dragon #2'], $cards['008']->names, 'no page recorded: no French name');
    }

    public function test_the_tokens_of_a_pack_are_named_after_their_description_and_keep_apart(): void
    {
        $cards = $this->byNumber($this->source()->fetchSet(self::TP1, 'TKN3'));

        self::assertSame(['001', '002', '003', '004', '005', '006', '007'], array_keys($cards));
        self::assertSame(['en' => 'Token (Grinder Token)', 'fr' => 'Jeton (Grinder Token)'], $cards['001']->names);
        self::assertSame('Token (card)|Grinder Token', $cards['001']->sourceCardId);
        self::assertSame('Token (card)|Skyblaster Token', $cards['002']->sourceCardId);
        self::assertSame(['C'], $this->rarities($cards['001']));
    }

    public function test_a_token_inserted_first_leaves_every_other_token_its_source_id(): void
    {
        $before = $this->idsByName($this->source()->fetchSet(self::TP1, 'TKN3'));
        // The wiki adds a token at 001: every other one moves down a number.
        $list = $this->wiki->pages[self::TP1];
        $list = (string) preg_replace_callback('/TKN3-EN(\d{3})/', static fn (array $m): string => \sprintf('TKN3-EN%03d', (int) $m[1] + 1), $list);
        $this->wiki->pages[self::TP1] = str_replace('|print=New artwork|'."\n", '|print=New artwork|'."\nTKN3-EN001; Token (card) // description::([[Lantern Token]])\n", $list);

        $after = $this->idsByName($this->source()->fetchSet(self::TP1, 'TKN3'));

        self::assertCount(8, $after);
        self::assertSame('Token (card)|Lantern Token', $after['Token (Lantern Token)']);
        unset($after['Token (Lantern Token)']);
        self::assertSame($before, $after);
    }

    public function test_entries_sharing_page_and_description_keep_apart_by_number(): void
    {
        $this->wiki->pages[self::TP1] = "{{Set list|region=EN|rarities=Common|\nTKN3-EN001; Token (card) // description::([[Grinder Token]])\nTKN3-EN002; Token (card) // description::([[Grinder Token]])\nTKN3-EN003; Token (card)\n}}";

        $ids = array_map(static fn (SourceCard $card): string => $card->sourceCardId, $this->source()->fetchSet(self::TP1, 'TKN3'));

        self::assertSame(['Token (card)|Grinder Token|001', 'Token (card)|Grinder Token|002', 'Token (card)'], $ids);
    }

    /**
     * @param list<SourceCard> $cards
     *
     * @return array<string, string> English name => source card id
     */
    private function idsByName(array $cards): array
    {
        $ids = [];
        foreach ($cards as $card) {
            $ids[$card->names['en']] = $card->sourceCardId;
        }

        return $ids;
    }

    public function test_a_description_with_quotes_and_piped_links_reads_plainly(): void
    {
        $cards = $this->byNumber($this->source()->fetchSet(self::BCTK, 'TKN4'));

        self::assertSame('Token (Ojama Token - Ojama Yellow)', $cards['008']->names['en']);
        self::assertSame('Token (Battle City)', $cards['014']->names['en']);
        self::assertSame(['SR'], $this->rarities($cards['008']));
        $vjump = $this->byNumber($this->source()->fetchSet(self::VJUMP, 'TKN3'));
        self::assertSame('Token (Asmo & Deus Token)', $vjump['002']->names['en']);
    }

    public function test_the_same_source_ids_come_back_on_a_second_read(): void
    {
        $first = array_map(static fn (SourceCard $card): string => $card->sourceCardId, $this->source()->fetchSet(self::TP1, 'TKN3'));
        $second = array_map(static fn (SourceCard $card): string => $card->sourceCardId, $this->source()->fetchSet(self::TP1, 'TKN3'));

        self::assertSame($first, $second);
    }

    public function test_a_card_list_grown_past_the_limit_is_not_read_again(): void
    {
        $lines = [];
        for ($i = 1; $i <= 1001; ++$i) {
            $lines[] = \sprintf('TKN3-EN%04d; Token (card) // description::(T%d)', $i, $i);
        }
        $this->wiki->pages[self::TP1] = "{{Set list|region=EN|rarities=Common|\n".implode("\n", $lines)."\n}}";

        $this->expectException(CatalogSourceUnavailable::class);

        $this->source()->fetchSet(self::TP1, 'TKN3');
    }

    public function test_a_card_list_gone_from_the_wiki_gives_no_card(): void
    {
        self::assertSame([], $this->source()->fetchSet('Set Card Lists:Gone (TCG-EN)', 'GONE'));
    }

    public function test_the_images_of_a_number_come_from_the_gallery_file_names(): void
    {
        $source = $this->source();

        self::assertSame(['C' => 'https://img.yugipedia.com/f/fd/LordofD-SK2-JP-C.jpg'], $source->imageUrls(self::SK2, '014'));
        self::assertSame(['UR' => self::url('Shrink-SK2-JP-UR.jpg')], $source->imageUrls(self::SK2, '020'));
        self::assertSame(['C' => self::url('Token-TKN3-EN-C-UE-Grinder.png')], $source->imageUrls(self::TP1, '001'));
        self::assertSame(['SR' => self::url('Token-TKN4-EN-SR-UE-OjamaYellow.png')], $source->imageUrls(self::BCTK, '008'));
        self::assertSame([], $source->imageUrls(self::TP2, '001'), 'no gallery recorded');
        self::assertSame([], $source->imageUrls(self::SK2, '999'));
    }

    public function test_the_fixture_mode_gives_the_placeholder_for_every_image(): void
    {
        self::assertSame(['C' => 'file:///app/fixtures/catalog/yugioh/placeholder.jpg'], $this->source('file:///app/fixtures/catalog/yugioh/placeholder.jpg')->imageUrls(self::SK2, '014'));
    }

    public function test_an_unreadable_wiki_is_unavailable(): void
    {
        $this->wiki->failures = [new MockResponse('', ['http_code' => 503]), new MockResponse('', ['http_code' => 503])];

        try {
            $this->source()->lookUp('SK2');
            self::fail('no failure');
        } catch (CatalogSourceUnavailable) {
        }

        $this->expectException(ImageUnavailable::class);
        $this->source()->imageUrls(self::SK2, '014');
    }

    private static function url(string $file): string
    {
        $hash = md5($file);

        return 'https://img.yugipedia.com/'.$hash[0].'/'.substr($hash, 0, 2).'/'.$file;
    }

    /**
     * @param list<SourceCard> $cards
     *
     * @return array<string, SourceCard>
     */
    private function byNumber(array $cards): array
    {
        $byNumber = [];
        foreach ($cards as $card) {
            $byNumber[$card->number] = $card;
        }

        return $byNumber;
    }

    /** @return list<string> */
    private function rarities(SourceCard $card): array
    {
        return array_map(static fn (SourcePrinting $printing): string => $printing->rarity->toString(), $card->printings);
    }
}
