<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Cardmarket;

use App\Pricing\Application\Exception\PriceSourceUnavailable;
use App\Pricing\Application\Port\PriceGuide;
use App\Pricing\Application\Port\PriceSource;
use App\Pricing\Application\Port\ProductList;
use App\Shared\Domain\Clock;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The public files of Cardmarket (https://downloads.s3.cardmarket.com/productCatalog/), through the shared HTTP
 * client (project User-Agent, per-host delay of ThrottledHttpClient).
 *
 * Respect of the source: each file is downloaded at most once every 20 hours and kept on disk. The body is
 * streamed to a temporary file of its own in the same directory, checked, then renamed over the cache: an interrupted or invalid download never
 * replaces the previous file.
 */
final readonly class CardmarketPriceSource implements PriceSource
{
    public const MAX_AGE = '-20 hours';
    public const MAX_BYTES = 100 * 1024 * 1024;
    public const MAX_DURATION_SECONDS = 300;

    private const PRODUCT_LIST_URL = 'https://downloads.s3.cardmarket.com/productCatalog/productList/products_singles_%d.json';
    private const PRICE_GUIDE_URL = 'https://downloads.s3.cardmarket.com/productCatalog/priceGuide/price_guide_%d.json';

    public function __construct(
        private HttpClientInterface $client,
        private Clock $clock,
        private string $cacheDirectory,
        private CardmarketFileReader $reader,
    ) {
    }

    public function productList(string $game, int $cardmarketGameId): ProductList
    {
        $path = $this->cachedFile(\sprintf(self::PRODUCT_LIST_URL, $cardmarketGameId), CardmarketFileReader::PRODUCTS);

        return $this->reader->productList($path, $game);
    }

    public function priceGuide(string $game, int $cardmarketGameId): PriceGuide
    {
        $path = $this->cachedFile(\sprintf(self::PRICE_GUIDE_URL, $cardmarketGameId), CardmarketFileReader::PRICE_GUIDES);

        return $this->reader->priceGuide($path);
    }

    /**
     * @param CardmarketFileReader::PRODUCTS|CardmarketFileReader::PRICE_GUIDES $list
     *
     * @throws PriceSourceUnavailable
     */
    private function cachedFile(string $url, string $list): string
    {
        $path = $this->cacheDirectory.'/'.basename((string) parse_url($url, \PHP_URL_PATH));
        clearstatcache(true, $path);
        $modifiedAt = is_file($path) ? filemtime($path) : false;
        if (false !== $modifiedAt && $modifiedAt > $this->clock->now()->modify(self::MAX_AGE)->getTimestamp()) {
            if ($this->isReadable($path, $list)) {
                return $path;
            }
            // A damaged cache would be served for 20 hours: it is removed and downloaded once again.
            // Another process may have removed it meanwhile: a missing file is not an error.
            @unlink($path);
        }

        if (!is_dir($this->cacheDirectory) && !mkdir($this->cacheDirectory, 0o775, true) && !is_dir($this->cacheDirectory)) {
            throw new PriceSourceUnavailable(\sprintf('Cannot create the Cardmarket cache directory "%s".', $this->cacheDirectory));
        }
        // A name of its own: two simultaneous downloads (worker and console) never write the same file.
        $temporary = tempnam($this->cacheDirectory, basename($path).'.');
        if (false === $temporary) {
            throw new PriceSourceUnavailable(\sprintf('Cannot create a temporary file in "%s".', $this->cacheDirectory));
        }
        $published = false;
        try {
            $this->download($url, $temporary);
            $this->reader->check($temporary, $list);
            // tempnam() creates the file private to its owner.
            chmod($temporary, 0o644);
            $published = rename($temporary, $path);
            if (!$published) {
                throw new PriceSourceUnavailable(\sprintf('Cannot replace the cached Cardmarket file "%s".', basename($path)));
            }
        } finally {
            if (!$published) {
                unlink($temporary);
            }
        }
        // The cache age is measured with the application clock.
        touch($path, $this->clock->now()->getTimestamp());

        return $path;
    }

    /**
     * @param CardmarketFileReader::PRODUCTS|CardmarketFileReader::PRICE_GUIDES $list
     */
    private function isReadable(string $path, string $list): bool
    {
        try {
            $this->reader->check($path, $list);
        } catch (PriceSourceUnavailable) {
            return false;
        }

        return true;
    }

    /**
     * @throws PriceSourceUnavailable
     */
    private function download(string $url, string $temporary): void
    {
        $handle = null;
        try {
            $response = $this->client->request('GET', $url, ['buffer' => false, 'max_duration' => self::MAX_DURATION_SECONDS]);
            $status = $response->getStatusCode();
            if (200 !== $status) {
                $response->cancel();
                throw new PriceSourceUnavailable(\sprintf('Cardmarket answered %d for "%s".', $status, $url));
            }
            $headers = $response->getHeaders(false);
            $length = $headers['content-length'][0] ?? null;
            $expected = null !== $length && ctype_digit($length) ? (int) $length : null;
            // An encoded body (gzip...) is inflated by the client while content-length keeps the encoded size: it is
            // then only a lower bound, and truncation is left to the JSON check.
            $encoding = strtolower(trim($headers['content-encoding'][0] ?? 'identity'));
            $exactLength = 'identity' === $encoding || '' === $encoding;
            if (null !== $expected && $expected > self::MAX_BYTES) {
                $response->cancel();
                throw new PriceSourceUnavailable(\sprintf('Cardmarket file "%s" is larger than %d bytes.', $url, self::MAX_BYTES));
            }

            $handle = fopen($temporary, 'w');
            if (false === $handle) {
                throw new PriceSourceUnavailable(\sprintf('Cannot write the Cardmarket file "%s".', $temporary));
            }
            $written = 0;
            foreach ($this->client->stream($response) as $chunk) {
                if ($chunk->isTimeout()) {
                    continue;
                }
                $content = $chunk->getContent();
                $written += \strlen($content);
                if ($written > self::MAX_BYTES) {
                    $response->cancel();
                    throw new PriceSourceUnavailable(\sprintf('Cardmarket file "%s" is larger than %d bytes.', $url, self::MAX_BYTES));
                }
                if (false === fwrite($handle, $content)) {
                    throw new PriceSourceUnavailable(\sprintf('Cannot write the Cardmarket file "%s".', $temporary));
                }
            }
            if ($exactLength && null !== $expected && $written !== $expected) {
                throw new PriceSourceUnavailable(\sprintf('Truncated Cardmarket file "%s": %d of %d bytes.', $url, $written, $expected));
            }
        } catch (ExceptionInterface $e) {
            throw new PriceSourceUnavailable(\sprintf('Cardmarket file "%s" could not be downloaded.', $url), previous: $e);
        } finally {
            if (\is_resource($handle)) {
                fclose($handle);
            }
        }
    }
}
