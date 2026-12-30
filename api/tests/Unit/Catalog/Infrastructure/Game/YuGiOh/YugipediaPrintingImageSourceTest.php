<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Infrastructure\Game\YuGiOh\YugipediaPrintingImageSource;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class YugipediaPrintingImageSourceTest extends TestCase
{
    /** Files of DarkMagicianthePharaohsServant on Yugipedia, listed on 2026-12-22. */
    private const DARK_MAGICIAN_FILES = [
        'DarkMagicianthePharaohsServant-DA01-AE-UE-OP-EA.png',
        'DarkMagicianthePharaohsServant-LOCH-JP-UR-EA.png',
        'DarkMagicianthePharaohsServant-MADU-EN-VG-EA.png',
        'DarkMagicianthePharaohsServant-MAMO-EN-GMR-1E.png',
        'DarkMagicianthePharaohsServant-MAMO-EN-UE-OP.png',
        'DarkMagicianthePharaohsServant-MAMO-EN-UR-1E-EA.png',
        'DarkMagicianthePharaohsServant-MAMO-EN-UR-1E.png',
        'DarkMagicianthePharaohsServant-MAMO-EU-UE-OP.png',
    ];

    /** @var list<array<string, string>> query of each request, in order */
    private array $queries = [];

    /** @var list<string> URL of each request, in order */
    private array $urls = [];

    /**
     * @param list<MockResponse> $responses
     */
    private function source(array $responses): YugipediaPrintingImageSource
    {
        $client = new MockHttpClient(function (string $method, string $url) use (&$responses): MockResponse {
            $this->urls[] = $url;
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
            /** @var array<string, string> $query */
            $this->queries[] = $query;

            return array_shift($responses) ?? throw new \LogicException('unexpected request '.$url);
        }, 'https://yugipedia.com/');

        return new YugipediaPrintingImageSource($client);
    }

    /** @param list<string> $names */
    private static function allImages(array $names, ?string $continue = null): MockResponse
    {
        $body = ['batchcomplete' => '', 'query' => ['allimages' => array_map(
            static fn (string $name): array => ['name' => $name, 'title' => 'File:'.$name],
            $names,
        )]];
        if (null !== $continue) {
            $body['continue'] = ['aicontinue' => $continue, 'continue' => '-||'];
        }

        return new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR));
    }

    /** @param array<string, string> $thumbs file name => thumb URL */
    private static function imageInfo(array $thumbs): MockResponse
    {
        $pages = [];
        $id = 1;
        foreach ($thumbs as $name => $thumb) {
            $pages[(string) $id++] = ['ns' => 6, 'title' => 'File:'.$name, 'imagerepository' => 'local', 'imageinfo' => [[
                'url' => $thumb,
            ]]];
        }

        return new MockResponse(json_encode(['batchcomplete' => '', 'query' => ['pages' => $pages]], \JSON_THROW_ON_ERROR));
    }

    /** @return list<RarityCode> */
    private static function rarities(string ...$codes): array
    {
        return array_values(array_map(RarityCode::fromString(...), $codes));
    }

    public function test_the_prefix_is_the_english_name_without_anything_but_letters_and_digits(): void
    {
        $source = $this->source([self::allImages([])]);

        self::assertSame([], $source->imageUrls('PHNI', 'Number 39: Utopia, Emissary of Light', self::rarities('UR')));
        self::assertCount(1, $this->queries);
        self::assertStringStartsWith('https://yugipedia.com/api.php?', $this->urls[0]);
        self::assertSame('query', $this->queries[0]['action']);
        self::assertSame('allimages', $this->queries[0]['list']);
        self::assertSame('Number39UtopiaEmissaryofLight-PHNI-', $this->queries[0]['aiprefix']);
        self::assertSame('size', $this->queries[0]['aiprop']);
        self::assertSame('500', $this->queries[0]['ailimit']);
        self::assertSame('json', $this->queries[0]['format']);
    }

    public function test_each_rarity_gets_its_own_file_and_extended_art_needs_the_ea_suffix(): void
    {
        $source = $this->source([
            self::allImages(self::DARK_MAGICIAN_FILES),
            self::imageInfo([
                'DarkMagicianthePharaohsServant-MAMO-EN-UR-1E.png' => 'https://img.yugipedia.com/thumb/a/ab/UR.png/420px-UR.png',
                'DarkMagicianthePharaohsServant-MAMO-EN-UR-1E-EA.png' => 'https://img.yugipedia.com/thumb/c/cd/EA.png/420px-EA.png',
                'DarkMagicianthePharaohsServant-MAMO-EN-GMR-1E.png' => 'https://img.yugipedia.com/thumb/e/ef/GMR.png/420px-GMR.png',
            ]),
        ]);

        $urls = $source->imageUrls('MAMO', "Dark Magician the Pharaoh's Servant", self::rarities('UR', 'EA', 'GMR', 'STR'));

        self::assertSame([
            'UR' => 'https://img.yugipedia.com/thumb/a/ab/UR.png/420px-UR.png',
            'EA' => 'https://img.yugipedia.com/thumb/c/cd/EA.png/420px-EA.png',
            'GMR' => 'https://img.yugipedia.com/thumb/e/ef/GMR.png/420px-GMR.png',
        ], $urls);
        self::assertCount(2, $this->queries, 'all chosen files in a single imageinfo request');
        $info = $this->queries[1];
        self::assertSame('query', $info['action']);
        self::assertSame('imageinfo', $info['prop']);
        self::assertSame('url', $info['iiprop']);
        self::assertArrayNotHasKey('iiurlwidth', $info, 'Yugipedia refuses thumbnails outside its own pages');
        self::assertSame('json', $info['format']);
        self::assertSame([
            'File:DarkMagicianthePharaohsServant-MAMO-EN-UR-1E.png',
            'File:DarkMagicianthePharaohsServant-MAMO-EN-UR-1E-EA.png',
            'File:DarkMagicianthePharaohsServant-MAMO-EN-GMR-1E.png',
        ], explode('|', $info['titles']));
    }

    public function test_a_european_file_is_chosen_only_without_an_english_one_and_op_files_never(): void
    {
        $source = $this->source([
            self::allImages([
                'CardX-SET1-EU-SR.png',
                'CardX-SET1-EN-SR-UE.png',
                'CardX-SET1-EU-SR-1E.png',
                'CardX-SET1-EU-UR-1E.png',
                'CardX-SET1-EN-SCR-OP.png',
                'CardX-SET1-EN-ScR-UE-OP.png',
                'CardX-SET1-EN-UtR-artwork.png',
                'CardX-SET1-FR-C.png',
            ]),
            self::imageInfo([
                'CardX-SET1-EN-SR-UE.png' => 'https://img.yugipedia.com/thumb/SR.png',
                'CardX-SET1-EU-UR-1E.png' => 'https://img.yugipedia.com/thumb/UR.png',
            ]),
        ]);

        $urls = $source->imageUrls('SET1', 'Card X', self::rarities('SR', 'UR', 'SCR', 'UTR', 'C'));

        self::assertSame(['SR' => 'https://img.yugipedia.com/thumb/SR.png', 'UR' => 'https://img.yugipedia.com/thumb/UR.png'], $urls);
        self::assertSame(['File:CardX-SET1-EN-SR-UE.png', 'File:CardX-SET1-EU-UR-1E.png'], explode('|', $this->queries[1]['titles']));
    }

    public function test_the_edition_order_is_1e_then_ue_then_le_then_none(): void
    {
        $source = $this->source([
            self::allImages(['CardX-SET1-EN-R.jpg', 'CardX-SET1-EN-R-LE.png', 'CardX-SET1-EN-R-UE.png', 'CardX-SET1-EN-C.png', 'CardX-SET1-EN-C-LE.png']),
            self::imageInfo([
                'CardX-SET1-EN-R-UE.png' => 'https://img.yugipedia.com/thumb/R.png',
                'CardX-SET1-EN-C-LE.png' => 'https://img.yugipedia.com/thumb/C.png',
            ]),
        ]);

        $source->imageUrls('SET1', 'Card X', self::rarities('R', 'C'));

        self::assertSame(['File:CardX-SET1-EN-R-UE.png', 'File:CardX-SET1-EN-C-LE.png'], explode('|', $this->queries[1]['titles']));
    }

    public function test_a_response_with_continue_triggers_a_second_listing_request(): void
    {
        $source = $this->source([
            self::allImages(['DarkMagicianthePharaohsServant-DA01-AE-UE-OP-EA.png'], continue: 'DarkMagicianthePharaohsServant-MAMO-EN-GMR-1E.png'),
            self::allImages(['DarkMagicianthePharaohsServant-MAMO-EN-GMR-1E.png']),
            self::imageInfo(['DarkMagicianthePharaohsServant-MAMO-EN-GMR-1E.png' => 'https://img.yugipedia.com/thumb/GMR.png']),
        ]);

        $urls = $source->imageUrls('MAMO', "Dark Magician the Pharaoh's Servant", self::rarities('GMR'));

        self::assertSame(['GMR' => 'https://img.yugipedia.com/thumb/GMR.png'], $urls);
        self::assertArrayNotHasKey('aicontinue', $this->queries[0]);
        self::assertSame('DarkMagicianthePharaohsServant-MAMO-EN-GMR-1E.png', $this->queries[1]['aicontinue']);
        self::assertSame('DarkMagicianthePharaohsServant-MAMO-', $this->queries[1]['aiprefix']);
    }

    public function test_results_are_matched_back_through_the_normalized_titles(): void
    {
        $body = ['query' => [
            'normalized' => [['from' => 'File:CardX-SET1-EN-SR.png', 'to' => 'File:CardX SET1 EN SR.png']],
            'pages' => ['-1' => ['title' => 'File:CardX SET1 EN SR.png', 'imageinfo' => [['url' => 'https://img.yugipedia.com/thumb/SR.png']]]],
        ]];
        $source = $this->source([
            self::allImages(['CardX-SET1-EN-SR.png']),
            new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR)),
        ]);

        self::assertSame(['SR' => 'https://img.yugipedia.com/thumb/SR.png'], $source->imageUrls('SET1', 'Card X', self::rarities('SR')));
    }

    public function test_a_thumbnail_outside_img_yugipedia_or_a_missing_one_is_left_out(): void
    {
        $body = ['query' => ['pages' => [
            '1' => ['title' => 'File:CardX-SET1-EN-SR.png', 'imageinfo' => [['url' => 'https://evil.example/SR.png']]],
            '2' => ['title' => 'File:CardX-SET1-EN-UR.png', 'missing' => ''],
        ]]];
        $source = $this->source([
            self::allImages(['CardX-SET1-EN-SR.png', 'CardX-SET1-EN-UR.png']),
            new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR)),
        ]);

        self::assertSame([], $source->imageUrls('SET1', 'Card X', self::rarities('SR', 'UR')));
    }

    public function test_files_too_heavy_or_too_big_are_skipped_before_any_download(): void
    {
        $body = ['query' => ['allimages' => [
            ['name' => 'CardX-SET1-EN-SR.png', 'size' => 15_000_001, 'width' => 1000, 'height' => 1000],
            ['name' => 'CardX-SET1-EN-UR.png', 'size' => 5_000_000, 'width' => 3000, 'height' => 2667],
            ['name' => 'CardX-SET1-EN-R.png', 'size' => 8_490_685, 'width' => 1475, 'height' => 2191],
            ['name' => 'CardX-SET1-EN-C.png'],
        ]]];
        $source = $this->source([
            new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR)),
            self::imageInfo(['CardX-SET1-EN-R.png' => 'https://img.yugipedia.com/R.png', 'CardX-SET1-EN-C.png' => 'https://img.yugipedia.com/C.png']),
        ]);

        $urls = $source->imageUrls('SET1', 'Card X', self::rarities('SR', 'UR', 'R', 'C'));

        self::assertSame(['R', 'C'], array_keys($urls));
        self::assertSame(['File:CardX-SET1-EN-R.png', 'File:CardX-SET1-EN-C.png'], explode('|', $this->queries[1]['titles']));
    }

    public function test_no_matching_file_sends_no_imageinfo_request(): void
    {
        $source = $this->source([self::allImages(self::DARK_MAGICIAN_FILES)]);

        self::assertSame([], $source->imageUrls('MAMO', "Dark Magician the Pharaoh's Servant", self::rarities('STR', 'X-mosaic')));
        self::assertCount(1, $this->queries);
    }

    public function test_a_name_without_letters_or_digits_sends_nothing(): void
    {
        $source = $this->source([]);

        self::assertSame([], $source->imageUrls('SET1', '???', self::rarities('UR')));
        self::assertSame([], $this->queries);
    }

    public function test_an_http_error_is_an_unavailable_image(): void
    {
        $source = $this->source([new MockResponse('oops', ['http_code' => 500])]);

        $this->expectException(ImageUnavailable::class);
        $source->imageUrls('SET1', 'Card X', self::rarities('UR'));
    }

    public function test_an_invalid_json_is_an_unavailable_image(): void
    {
        $source = $this->source([new MockResponse('{not json')]);

        $this->expectException(ImageUnavailable::class);
        $source->imageUrls('SET1', 'Card X', self::rarities('UR'));
    }

    public function test_an_unreadable_imageinfo_response_is_an_unavailable_image(): void
    {
        $source = $this->source([self::allImages(['CardX-SET1-EN-UR.png']), new MockResponse('{"error":{"code":"badtitle"}}')]);

        $this->expectException(ImageUnavailable::class);
        $source->imageUrls('SET1', 'Card X', self::rarities('UR'));
    }

    public function test_a_transport_error_is_an_unavailable_image(): void
    {
        $source = $this->source([new MockResponse('', ['error' => 'host unreachable'])]);

        $this->expectException(ImageUnavailable::class);
        $source->imageUrls('SET1', 'Card X', self::rarities('UR'));
    }

    public function test_an_extended_art_is_confirmed_by_an_ea_file_of_the_card_in_the_set(): void
    {
        $source = $this->source([self::allImages([
            'BorreloadLiberatorDragon-MAMS-EN-UR-1E-EA.png',
            'BorreloadLiberatorDragon-MAMS-EN-UR-1E.png',
            'BorreloadLiberatorDragon-MAMS-EN-StR-1E.png',
        ])]);

        self::assertTrue($source->confirmsExtendedArt('MAMS', 'Borreload Liberator Dragon'));
        self::assertCount(1, $this->queries, 'the file list only, no image info');
        self::assertSame('BorreloadLiberatorDragon-MAMS-', $this->queries[0]['aiprefix']);
    }

    public function test_an_extended_art_is_not_confirmed_without_an_ea_file_or_by_a_proxy_or_another_set(): void
    {
        $source = $this->source([
            self::allImages(['CardX-MAMS-EN-UR-1E.png', 'CardX-MAMS-EN-GMR-1E.png']),
            self::allImages(['CardX-MAMS-EN-UE-OP-EA.png', 'CardX-MAMS-JP-UR-EA.png']),
            self::allImages([]),
        ]);

        self::assertFalse($source->confirmsExtendedArt('MAMS', 'Card X'));
        self::assertFalse($source->confirmsExtendedArt('MAMS', 'Card X'));
        self::assertFalse($source->confirmsExtendedArt('MAMS', 'Card X'));
    }

    public function test_a_failed_extended_art_lookup_is_an_error(): void
    {
        $source = $this->source([new MockResponse('oops', ['http_code' => 500])]);

        $this->expectException(ImageUnavailable::class);
        $source->confirmsExtendedArt('MAMS', 'Card X');
    }
}
