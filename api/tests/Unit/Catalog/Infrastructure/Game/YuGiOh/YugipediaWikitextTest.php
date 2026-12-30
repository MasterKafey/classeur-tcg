<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Infrastructure\Game\YuGiOh\YugipediaWikitext;
use App\Tests\Catalog\Yugipedia\FakeYugipedia;
use PHPUnit\Framework\TestCase;

/**
 * Against excerpts of Yugipedia recorded on 2026-12-30 (tests/Fixtures/yugipedia): the set pages are cut after their
 * infobox, the card lists are whole.
 */
final class YugipediaWikitextTest extends TestCase
{
    private static function page(string $file, string $title): string
    {
        return FakeYugipedia::fixturePages($file)[$title] ?? throw new \LogicException('no page '.$title);
    }

    public function test_reads_the_fields_of_the_set_infobox(): void
    {
        $fields = YugipediaWikitext::infobox(self::page('set-pages.json', 'Legend of Blue Eyes White Dragon'));

        self::assertSame('LOB-EN', $fields['en_prefix']);
        self::assertSame('LOB', $fields['na_prefix']);
        self::assertSame('LOB-E', $fields['eu_prefix']);
        self::assertSame('LDD-F', $fields['fr_prefix']);
        self::assertSame('LOB-G', $fields['de_prefix']);
        self::assertSame('LDD-I', $fields['it_prefix']);
        self::assertSame('LDB-P', $fields['pt_prefix']);
        self::assertSame('LDD-S', $fields['sp_prefix']);
        self::assertSame('Blue-Eyes White Dragon', $fields['cover_card']);
        self::assertSame('Metal Raiders', $fields['next']);
    }

    public function test_comments_links_and_nested_templates_do_not_split_the_fields(): void
    {
        $fields = YugipediaWikitext::infobox(self::page('set-pages.json', 'Starter Deck: Kaiba'));

        self::assertSame('DDK-F', $fields['fr_prefix']);
        self::assertSame('MIK-I', $fields['it_prefix']);
        self::assertSame('BIK-S', $fields['sp_prefix']);
        self::assertSame('December 2002', $fields['eu_release_date'], 'the comment after the date is dropped');
        self::assertSame('[[Starter Deck]]', $fields['type']);
        self::assertStringStartsWith('{{Ruby|', $fields['ko_name']);
    }

    public function test_a_page_without_the_infobox_has_no_fields(): void
    {
        self::assertSame([], YugipediaWikitext::infobox("{{Set page header}}\nNothing here"));
        self::assertSame([], YugipediaWikitext::infobox('{{Infobox set | unclosed = yes'));
    }

    public function test_reads_the_numbers_and_names_of_a_card_list(): void
    {
        $entries = YugipediaWikitext::setList(self::page('set-card-lists.json', 'Set Card Lists:Legend of Blue Eyes White Dragon (TCG-FR)'));

        self::assertCount(103, $entries);
        self::assertSame(['code' => 'LDD-F000', 'name' => 'Tri-Horned Dragon'], $entries[0]);
        self::assertSame(['code' => 'LDD-F002', 'name' => 'Skull Servant'], $entries[2]);
    }

    public function test_the_options_after_the_double_slash_are_not_part_of_the_name(): void
    {
        $entries = YugipediaWikitext::setList(self::page('set-card-lists.json', 'Set Card Lists:Legend of Blue Eyes White Dragon (TCG-NA)'));

        self::assertCount(126, $entries);
        self::assertSame(['code' => 'LOB-012', 'name' => 'Trial of Nightmare'], $entries[12]);
    }

    public function test_entries_without_a_code_are_skipped(): void
    {
        $entries = YugipediaWikitext::setList("{{Set list|region=EN|\n; Token card; Common\nABC-EN001; Card; Rare\n}}");

        self::assertSame([['code' => 'ABC-EN001', 'name' => 'Card']], $entries);
    }
}
