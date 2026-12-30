<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Infrastructure\Game\YuGiOh\YugipediaPages;
use App\Tests\Catalog\Yugipedia\FakeYugipedia;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\Response\MockResponse;

final class YugipediaPagesTest extends TestCase
{
    private FakeYugipedia $wiki;

    private ArrayAdapter $cache;

    protected function setUp(): void
    {
        $this->wiki = FakeYugipedia::withFixtures();
        $this->cache = new ArrayAdapter();
    }

    private function pages(): YugipediaPages
    {
        return new YugipediaPages($this->wiki->client(), $this->cache);
    }

    public function test_an_answer_larger_than_the_cap_is_unavailable_and_not_kept(): void
    {
        // A well-formed answer, only too large.
        $this->wiki->failures[] = new MockResponse(json_encode(['query' => ['pages' => [
            ['title' => 'Starter Deck: Kaiba', 'revisions' => [['slots' => ['main' => ['content' => str_repeat('x', 5000)]]]]],
        ]]], \JSON_THROW_ON_ERROR));

        try {
            (new YugipediaPages($this->wiki->client(), $this->cache, 1000))->fetch(['Starter Deck: Kaiba']);
            self::fail('an oversized answer was read');
        } catch (CatalogSourceUnavailable) {
        }
        self::assertArrayHasKey('Starter Deck: Kaiba', $this->pages()->fetch(['Starter Deck: Kaiba']), 'asked again, not cached as missing');
    }

    public function test_reads_the_wikitext_of_each_title_found_keyed_by_the_title_asked(): void
    {
        $pages = $this->pages()->fetch(['Starter Deck: Kaiba', 'Starter_Deck:_Yugi', 'Nowhere']);

        self::assertSame(['Starter Deck: Kaiba', 'Starter_Deck:_Yugi'], array_keys($pages));
        self::assertSame('Starter Deck: Yugi', $pages['Starter_Deck:_Yugi']->title);
        self::assertStringContainsString('fr_prefix       = DDK-F', $pages['Starter Deck: Kaiba']->wikitext);
    }

    public function test_follows_the_redirects_and_gives_the_final_title(): void
    {
        $this->wiki->redirects['LOB'] = 'Legend of Blue Eyes White Dragon';

        $pages = $this->pages()->fetch(['LOB']);

        self::assertSame('Legend of Blue Eyes White Dragon', $pages['LOB']->title);
        $query = $this->wiki->queries[0];
        self::assertSame(['query', 'revisions', 'content', 'main', '1', 'json', '2'], [$query['action'], $query['prop'], $query['rvprop'], $query['rvslots'], $query['redirects'], $query['format'], $query['formatversion']]);
    }

    public function test_asks_at_most_fifty_titles_per_request(): void
    {
        $titles = array_map(static fn (int $i): string => 'Page '.$i, range(1, 120));

        $this->pages()->fetch($titles);

        self::assertSame([50, 50, 20], array_map('count', $this->wiki->requests));
    }

    public function test_a_title_already_read_is_not_asked_again_found_or_missing(): void
    {
        $this->pages()->fetch(['Starter Deck: Kaiba', 'Nowhere']);
        $pages = $this->pages()->fetch(['Starter Deck: Kaiba', 'Nowhere', 'Starter Deck: Yugi']);

        self::assertSame([['Starter Deck: Kaiba', 'Nowhere'], ['Starter Deck: Yugi']], $this->wiki->requests);
        self::assertSame(['Starter Deck: Kaiba', 'Starter Deck: Yugi'], array_keys($pages));
    }

    public function test_titles_mediawiki_cannot_take_are_never_asked(): void
    {
        $pages = $this->pages()->fetch(['A | B', 'C [D]', '{E}', '  ', 'Starter Deck: Kaiba']);

        self::assertSame([['Starter Deck: Kaiba']], $this->wiki->requests);
        self::assertSame(['Starter Deck: Kaiba'], array_keys($pages));
    }

    public function test_an_http_error_makes_the_source_unavailable(): void
    {
        $this->wiki->failures[] = new MockResponse('', ['http_code' => 503]);

        $this->expectException(CatalogSourceUnavailable::class);

        $this->pages()->fetch(['Starter Deck: Kaiba']);
    }

    public function test_an_api_error_makes_the_source_unavailable(): void
    {
        $this->wiki->failures[] = new MockResponse('{"error":{"code":"invalidtitle"}}');

        $this->expectException(CatalogSourceUnavailable::class);

        $this->pages()->fetch(['Starter Deck: Kaiba']);
    }
}
