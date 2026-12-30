<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Infrastructure\Game\YuGiOh\YugipediaSetWikitext;
use App\Tests\Catalog\Yugipedia\FakeYugipedia;
use PHPUnit\Framework\TestCase;

/**
 * Against the recorded pages of fixtures/catalog/yugioh/yugipedia-sets.json.
 */
final class YugipediaSetWikitextTest extends TestCase
{
    /** @var array<string, string> */
    private static array $pages;

    public static function setUpBeforeClass(): void
    {
        self::$pages = FakeYugipedia::fromRecording(__DIR__.'/../../../../../../fixtures/catalog/yugioh/yugipedia-sets.json')->pages;
    }

    public function test_tells_a_set_page_from_a_disambiguation_page_and_a_card_page(): void
    {
        self::assertTrue(YugipediaSetWikitext::isSetPage(self::$pages['Structure Deck: Kaiba Volume 2']));
        self::assertFalse(YugipediaSetWikitext::isSetPage(self::$pages['TKN3']));
        self::assertFalse(YugipediaSetWikitext::isSetPage(self::$pages['Lord of D.']));
        self::assertTrue(YugipediaSetWikitext::isDisambiguation(self::$pages['TKN3']));
        self::assertFalse(YugipediaSetWikitext::isDisambiguation(self::$pages['Token Pack Version 1.0']));
    }

    public function test_reads_the_sets_of_a_disambiguation_page_without_the_see_also_section(): void
    {
        self::assertSame(['V Jump Edition 2 Token Pack', 'Token Pack Version 1.0', 'Token Pack Version 2.0'], YugipediaSetWikitext::disambiguationLinks(self::$pages['TKN3']));

        $tkn4 = YugipediaSetWikitext::disambiguationLinks(self::$pages['TKN4']);
        self::assertCount(22, $tkn4);
        self::assertContains('Battle City Tournament Kit', $tkn4);
        self::assertNotContains('TKN (disambiguation)', $tkn4);
    }

    public function test_reads_the_regions_of_the_card_lists_of_a_set(): void
    {
        self::assertSame(['JP'], YugipediaSetWikitext::listRegions(self::$pages['Structure Deck: Kaiba Volume 2']));
        self::assertSame(['EN', 'FR', 'DE', 'IT', 'SP'], YugipediaSetWikitext::listRegions(self::$pages['Token Pack Version 1.0']));
        self::assertSame(['JP'], YugipediaSetWikitext::listRegions("{{Set navigation\n| lists        = JP\n}}"));
        self::assertSame([], YugipediaSetWikitext::listRegions('No list.'));
    }

    public function test_reads_the_entries_of_a_set_list_with_the_default_rarities(): void
    {
        $entries = YugipediaSetWikitext::setListEntries(self::$pages['Set Card Lists:Structure Deck: Kaiba Volume 2 (OCG-JP)']);

        self::assertCount(57, $entries);
        self::assertSame(['code' => 'SK2-001', 'name' => 'Blue-Eyes White Dragon', 'rarities' => ['Common'], 'description' => null], $entries[0]);
        self::assertSame(['code' => 'SK2-014', 'name' => 'Lord of D.', 'rarities' => ['Common'], 'description' => null], $entries[13]);
        self::assertSame(['Ultra Rare'], $entries[19]['rarities'], 'SK2-020; Shrink; Ultra Rare; New');
        self::assertSame('Luster Dragon #2', $entries[7]['name']);
    }

    public function test_reads_token_entries_with_their_description_and_empty_rarity_fields(): void
    {
        $entries = YugipediaSetWikitext::setListEntries(self::$pages['Set Card Lists:Token Pack Version 2.0 (TCG-EN)']);

        self::assertCount(9, $entries);
        self::assertSame(['code' => 'TKN3-EN001', 'name' => 'Token (card)', 'rarities' => ['Common'], 'description' => '([[Grinder Token]])'], $entries[0]);
        self::assertSame(['code' => 'TKN3-EN008', 'name' => 'Token (card)', 'rarities' => ['Common'], 'description' => '([[Lamb Token]])'], $entries[7], 'TKN3-EN008; Token (card);; New artwork// ...');
    }

    public function test_reads_several_lists_and_rarities_and_skips_lines_without_a_code(): void
    {
        $wikitext = "{{Set list|region=EN|rarities=Super Rare|\nAB-EN001; Card A; Ultra Rare, Secret Rare\n; No number\nAB-EN002; Card &amp; B\n}}\n<!-- AB-EN009; Hidden -->\n{{Set list|region=EN|\nAB-EN003; Card C; ScR\n}}";

        self::assertSame([
            ['code' => 'AB-EN001', 'name' => 'Card A', 'rarities' => ['Ultra Rare', 'Secret Rare'], 'description' => null],
            ['code' => 'AB-EN002', 'name' => 'Card & B', 'rarities' => ['Super Rare'], 'description' => null],
            ['code' => 'AB-EN003', 'name' => 'Card C', 'rarities' => ['ScR'], 'description' => null],
        ], YugipediaSetWikitext::setListEntries($wikitext));
    }

    public function test_builds_the_file_names_of_a_set_gallery_as_yugipedia_does(): void
    {
        $sk2 = YugipediaSetWikitext::galleryFiles('Set Card Galleries:Structure Deck: Kaiba Volume 2 (OCG-JP)', self::$pages['Set Card Galleries:Structure Deck: Kaiba Volume 2 (OCG-JP)']);
        self::assertSame(['code' => 'SK2-014', 'rarity' => 'Common', 'file' => 'LordofD-SK2-JP-C.jpg'], $sk2[13]);
        self::assertSame(['code' => 'SK2-020', 'rarity' => 'UR', 'file' => 'Shrink-SK2-JP-UR.jpg'], $sk2[19]);
        self::assertSame(['code' => 'SK2-038', 'rarity' => 'Common', 'file' => 'RingofDestruction-SK2-JP-C.png'], $sk2[37], 'png without an extension option');
        self::assertSame('LusterDragon2-SK2-JP-C.jpg', $sk2[7]['file']);

        $tokens = YugipediaSetWikitext::galleryFiles('Set Card Galleries:Token Pack Version 1.0 (TCG-EN-UE)', self::$pages['Set Card Galleries:Token Pack Version 1.0 (TCG-EN-UE)']);
        self::assertSame(['code' => 'TKN3-EN001', 'rarity' => 'Common', 'file' => 'Token-TKN3-EN-C-UE-Grinder.png'], $tokens[0]);
    }

    public function test_reads_the_files_of_an_old_raw_gallery(): void
    {
        $files = YugipediaSetWikitext::galleryFiles('Set Card Galleries:Battle City Tournament Kit (TCG-EN-UE)', self::$pages['Set Card Galleries:Battle City Tournament Kit (TCG-EN-UE)']);

        self::assertCount(7, $files);
        self::assertSame(['code' => 'TKN4-EN008', 'rarity' => 'SR', 'file' => 'Token-TKN4-EN-SR-UE-OjamaYellow.png'], $files[0]);
    }

    public function test_the_image_name_of_a_card_follows_yugipedia(): void
    {
        self::assertSame('BlueEyesWhiteDragon', YugipediaSetWikitext::imageName('Blue-Eyes White Dragon'));
        self::assertSame('FiendsHand', YugipediaSetWikitext::imageName("Fiend's Hand"));
        self::assertSame('Jinzo7', YugipediaSetWikitext::imageName('Jinzo #7'));
        self::assertSame('StardustDragonAssaultMode', YugipediaSetWikitext::imageName('Stardust Dragon/Assault Mode'));
        self::assertSame('RedNova', YugipediaSetWikitext::imageName('Red Nova (card)'));
        self::assertSame('Token', YugipediaSetWikitext::imageName('Token (card)'));
        self::assertSame('FiendsHand', YugipediaSetWikitext::imageName('Fiend&#39;s Hand'));
    }
}
