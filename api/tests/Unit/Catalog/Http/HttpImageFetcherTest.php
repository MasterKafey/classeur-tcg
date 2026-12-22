<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Http;

use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Infrastructure\Http\HttpImageFetcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class HttpImageFetcherTest extends TestCase
{
    private const JPEG = "\xFF\xD8\xFF\xE0fake jpeg";

    private string $root;

    /** @var list<array{string, string}> */
    private array $requests = [];

    /** @var list<array<mixed>> */
    private array $options = [];

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/classeur-fetcher-'.bin2hex(random_bytes(4));
        mkdir($this->root.'/fixtures/catalog', 0o777, true);
        mkdir($this->root.'/fixtures-evil', 0o777, true);
        file_put_contents($this->root.'/fixtures/catalog/placeholder.jpg', self::JPEG);
        file_put_contents($this->root.'/fixtures/catalog/notes.txt', 'not an image');
        file_put_contents($this->root.'/fixtures-evil/placeholder.jpg', self::JPEG);
        file_put_contents($this->root.'/secret.jpg', self::JPEG);
    }

    protected function tearDown(): void
    {
        foreach (['fixtures/catalog/placeholder.jpg', 'fixtures/catalog/notes.txt', 'fixtures-evil/placeholder.jpg', 'secret.jpg'] as $file) {
            @unlink($this->root.'/'.$file);
        }
        foreach (['fixtures/catalog', 'fixtures', 'fixtures-evil', ''] as $directory) {
            @rmdir($this->root.'/'.$directory);
        }
    }

    public function test_an_https_image_is_downloaded_through_the_client(): void
    {
        $bytes = $this->fetcher(new MockResponse(self::JPEG))->fetch('https://images.ygoprodeck.com/images/cards/89631139.jpg');

        self::assertSame(self::JPEG, $bytes);
        self::assertSame([['GET', 'https://images.ygoprodeck.com/images/cards/89631139.jpg']], $this->requests);
    }

    public function test_fetch_any_accepts_png_and_jpeg_but_fetch_still_wants_a_jpeg(): void
    {
        $png = "\x89PNG\r\n\x1A\nfake png";

        self::assertSame($png, $this->fetcher(new MockResponse($png))->fetchAny('https://img.yugipedia.com/a.png'));
        self::assertSame(self::JPEG, $this->fetcher(new MockResponse(self::JPEG))->fetchAny('https://img.yugipedia.com/a.jpg'));
        self::assertSame(self::JPEG, $this->fetcher(new MockResponse(''))->fetchAny('file://'.$this->root.'/fixtures/catalog/placeholder.jpg'));
        $this->expectException(ImageUnavailable::class);
        $this->fetcher(new MockResponse($png))->fetch('https://img.yugipedia.com/a.png');
    }

    public function test_fetch_any_applies_the_same_checks(): void
    {
        $refused = [
            ['http://img.yugipedia.com/a.png', new MockResponse(self::JPEG)],
            ['file://'.$this->root.'/secret.jpg', new MockResponse('')],
            ['https://img.yugipedia.com/a.gif', new MockResponse('GIF89a')],
            ['https://img.yugipedia.com/a.jpg', new MockResponse(self::JPEG, ['http_code' => 302])],
            ['https://img.yugipedia.com/a.jpg', new MockResponse(self::JPEG.str_repeat('x', 100))],
        ];
        $accepted = [];
        foreach ($refused as $i => [$url, $response]) {
            $fetcher = new HttpImageFetcher(new MockHttpClient($response), $this->root.'/fixtures', 5_000_000, 50);
            try {
                $fetcher->fetchAny($url);
                $accepted[] = $i;
            } catch (ImageUnavailable) {
            }
        }
        self::assertSame([], $accepted, 'cases that were not refused');
    }

    private const PNG_HEAD = "\x89PNG\r\n\x1A\n";

    public function test_fetch_any_has_its_own_larger_cap(): void
    {
        $png = self::PNG_HEAD.str_repeat('x', 100);
        $fetcher = new HttpImageFetcher(new MockHttpClient(new MockResponse($png)), $this->root.'/fixtures', 50, 1000);
        self::assertSame($png, $fetcher->fetchAny('https://img.yugipedia.com/a.png'));

        $this->expectException(ImageUnavailable::class);
        $this->expectExceptionMessage('too large');
        (new HttpImageFetcher(new MockHttpClient(new MockResponse(self::JPEG.str_repeat('x', 100))), $this->root.'/fixtures', 50, 1000))->fetch('https://img.yugipedia.com/a.jpg');
    }

    public function test_a_redirection_is_not_followed(): void
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $this->requests[] = [$method, $url];
            $this->options[] = $options;

            return new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location' => 'http://169.254.169.254/latest/meta-data']]);
        });

        try {
            (new HttpImageFetcher($client, $this->root.'/fixtures'))->fetch('https://images.example.test/1.jpg');
            self::fail('expected ImageUnavailable');
        } catch (ImageUnavailable) {
        }

        self::assertSame([['GET', 'https://images.example.test/1.jpg']], $this->requests, 'the Location is never requested');
        self::assertSame(0, $this->options[0]['max_redirects']);
    }

    public function test_an_http_error_is_an_unavailable_image(): void
    {
        $this->expectException(ImageUnavailable::class);

        $this->fetcher(new MockResponse('missing', ['http_code' => 404]))->fetch('https://images.example.test/1.jpg');
    }

    public function test_a_transport_error_is_an_unavailable_image(): void
    {
        $this->expectException(ImageUnavailable::class);

        $this->fetcher(new MockResponse((static function (): \Generator {
            yield new TransportException('connection reset');
        })()))->fetch('https://images.example.test/1.jpg');
    }

    public function test_a_body_that_is_not_a_jpeg_is_refused(): void
    {
        $this->expectException(ImageUnavailable::class);
        $this->expectExceptionMessage('not a JPEG');

        $this->fetcher(new MockResponse('<html>nope</html>'))->fetch('https://images.example.test/1.jpg');
    }

    public function test_an_empty_body_is_refused(): void
    {
        $this->expectException(ImageUnavailable::class);

        $this->fetcher(new MockResponse(''))->fetch('https://images.example.test/1.jpg');
    }

    public function test_a_body_too_large_is_refused(): void
    {
        $this->expectException(ImageUnavailable::class);
        $this->expectExceptionMessage('too large');

        $this->fetcher(new MockResponse(self::JPEG), maxBytes: 5)->fetch('https://images.example.test/1.jpg');
    }

    public function test_a_body_at_the_size_limit_is_accepted(): void
    {
        self::assertSame(self::JPEG, $this->fetcher(new MockResponse(self::JPEG), maxBytes: \strlen(self::JPEG))->fetch('https://images.example.test/1.jpg'));
    }

    public function test_a_fixture_file_is_read_from_disk(): void
    {
        $bytes = $this->fetcher()->fetch('file://'.$this->root.'/fixtures/catalog/placeholder.jpg');

        self::assertSame(self::JPEG, $bytes);
        self::assertSame([], $this->requests);
    }

    public function test_a_fixture_file_that_is_not_a_jpeg_is_refused(): void
    {
        $this->expectException(ImageUnavailable::class);

        $this->fetcher()->fetch('file://'.$this->root.'/fixtures/catalog/notes.txt');
    }

    /** @return iterable<string, array{string}> */
    public static function refusedUrls(): iterable
    {
        yield 'plain http' => ['http://images.example.test/1.jpg'];
        yield 'ftp' => ['ftp://images.example.test/1.jpg'];
        yield 'no scheme' => ['/etc/passwd'];
        yield 'file outside the project' => ['file:///etc/passwd'];
        yield 'file next to the fixtures' => ['file://{root}/secret.jpg'];
        yield 'file escaping the fixtures' => ['file://{root}/fixtures/catalog/../../secret.jpg'];
        yield 'directory sharing the prefix' => ['file://{root}/fixtures-evil/placeholder.jpg'];
        yield 'missing fixture' => ['file://{root}/fixtures/catalog/missing.jpg'];
        yield 'the fixtures directory itself' => ['file://{root}/fixtures'];
    }

    #[DataProvider('refusedUrls')]
    public function test_other_urls_are_refused(string $url): void
    {
        $this->expectException(ImageUnavailable::class);

        try {
            $this->fetcher(new MockResponse(self::JPEG))->fetch(str_replace('{root}', $this->root, $url));
        } finally {
            self::assertSame([], $this->requests);
        }
    }

    /** @param positive-int $maxBytes */
    private function fetcher(?MockResponse $response = null, int $maxBytes = 5_000_000): HttpImageFetcher
    {
        $client = new MockHttpClient(function (string $method, string $url) use ($response): MockResponse {
            $this->requests[] = [$method, $url];

            return $response ?? throw new \LogicException('no request expected');
        });

        return new HttpImageFetcher($client, $this->root.'/fixtures', $maxBytes);
    }
}
