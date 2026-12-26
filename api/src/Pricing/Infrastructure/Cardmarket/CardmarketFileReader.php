<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Cardmarket;

use App\Pricing\Application\Exception\PriceSourceUnavailable;
use App\Pricing\Application\Port\GuideEntry;
use App\Pricing\Application\Port\PriceGuide;
use App\Pricing\Application\Port\ProductList;
use App\Pricing\Domain\MarketProduct;
use App\Pricing\Domain\Price;
use App\Pricing\Domain\ProductId;
use JsonMachine\Exception\JsonMachineException;
use JsonMachine\Items;
use JsonMachine\JsonDecoder\ExtJsonDecoder;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Reads the Cardmarket files (product list, price guide) as streams: one entry in memory at a time, whatever the
 * size of the file (15 MB and more for the price guide). Only these shapes are read, other fields are ignored:
 * {"createdAt", "products": [{"idProduct", "name", "idExpansion"}]} and
 * {"createdAt", "priceGuides": [{"idProduct", "avg", "low", "trend", "avg1", "avg7", "avg30", "avg-foil", ...}]}.
 * The shiny price of a product is in its "-foil" fields (Magic, Yu-Gi-Oh!) or "-holo" fields (Pokemon): each
 * field reads "X-foil", else "X-holo", else nothing.
 */
final readonly class CardmarketFileReader
{
    public const PRODUCTS = 'products';
    public const PRICE_GUIDES = 'priceGuides';

    private const PRICE_DATE_TIMEZONE = 'Europe/Paris';

    public function __construct(private LoggerInterface $logger = new NullLogger())
    {
    }

    /**
     * @throws PriceSourceUnavailable
     */
    public function productList(string $path, string $game): ProductList
    {
        return new ProductList($this->createdAt($path), $this->products($path, $game));
    }

    /**
     * @throws PriceSourceUnavailable
     */
    public function priceGuide(string $path): PriceGuide
    {
        $date = $this->createdAt($path)->setTimezone(new \DateTimeZone(self::PRICE_DATE_TIMEZONE))->format('Y-m-d');

        return new PriceGuide($date, $this->entries($path));
    }

    /**
     * Checks a downloaded file before it replaces the cache: a readable createdAt, then the whole list parsed
     * (a truncated or invalid body fails here), and a document that ends where it should.
     *
     * @param self::PRODUCTS|self::PRICE_GUIDES $list
     *
     * @throws PriceSourceUnavailable
     */
    public function check(string $path, string $list): void
    {
        $this->createdAt($path);
        try {
            foreach (Items::fromFile($path, ['pointer' => '/'.$list, 'decoder' => new ExtJsonDecoder(true)]) as $entry) {
                // parsing is the check
            }
        } catch (JsonMachineException $e) {
            throw new PriceSourceUnavailable(\sprintf('Unreadable Cardmarket file "%s".', basename($path)), previous: $e);
        }

        // The parser stops after the list: the bytes after it are only checked to end the object.
        if ('}' !== $this->lastNonBlankByte($path)) {
            throw new PriceSourceUnavailable(\sprintf('Truncated Cardmarket file "%s".', basename($path)));
        }
    }

    /**
     * @throws PriceSourceUnavailable
     */
    private function createdAt(string $path): \DateTimeImmutable
    {
        try {
            foreach (Items::fromFile($path, ['pointer' => '/createdAt']) as $value) {
                if (\is_string($value) && 1 === preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $value)) {
                    return new \DateTimeImmutable($value);
                }
                break;
            }
        } catch (\Exception $e) { // JsonMachineException, or a date the constructor refuses
            throw new PriceSourceUnavailable(\sprintf('Unreadable createdAt in Cardmarket file "%s".', basename($path)), previous: $e);
        }

        throw new PriceSourceUnavailable(\sprintf('Missing createdAt in Cardmarket file "%s".', basename($path)));
    }

    /**
     * @return \Generator<int, MarketProduct>
     */
    private function products(string $path, string $game): \Generator
    {
        $skipped = 0;
        try {
            foreach ($this->items($path, self::PRODUCTS) as $product) {
                $id = $product['idProduct'] ?? null;
                $name = $product['name'] ?? null;
                $expansionId = $product['idExpansion'] ?? null;
                if (!\is_int($id) || $id <= 0 || !\is_string($name) || '' === trim($name) || !\is_int($expansionId) || $expansionId <= 0) {
                    ++$skipped;
                    continue;
                }

                yield new MarketProduct($game, ProductId::fromInt($id), $name, $expansionId);
            }
        } finally {
            // Also when the reader stops early or the file is unreadable.
            $this->logSkipped($path, $skipped);
        }
    }

    /**
     * @return \Generator<int, GuideEntry>
     */
    private function entries(string $path): \Generator
    {
        $skipped = 0;
        try {
            foreach ($this->items($path, self::PRICE_GUIDES) as $entry) {
                $id = $entry['idProduct'] ?? null;
                if (!\is_int($id) || $id <= 0) {
                    ++$skipped;
                    continue;
                }

                yield new GuideEntry(
                    $id,
                    Price::fromEuros($entry['avg'] ?? null, $entry['low'] ?? null, $entry['trend'] ?? null, $entry['avg1'] ?? null, $entry['avg7'] ?? null, $entry['avg30'] ?? null),
                    Price::fromEuros(self::shiny($entry, 'avg'), self::shiny($entry, 'low'), self::shiny($entry, 'trend'), self::shiny($entry, 'avg1'), self::shiny($entry, 'avg7'), self::shiny($entry, 'avg30')),
                );
            }
        } finally {
            $this->logSkipped($path, $skipped);
        }
    }

    /**
     * The shiny value of $field: "$field-foil", else "$field-holo", else null.
     *
     * @param array<mixed> $entry
     */
    private static function shiny(array $entry, string $field): mixed
    {
        return $entry[$field.'-foil'] ?? $entry[$field.'-holo'] ?? null;
    }

    /**
     * @return \Generator<int, array<mixed>> the entries of the list that are objects; any other one is yielded as []
     *
     * @throws PriceSourceUnavailable
     */
    private function items(string $path, string $list): \Generator
    {
        try {
            foreach (Items::fromFile($path, ['pointer' => '/'.$list, 'decoder' => new ExtJsonDecoder(true)]) as $item) {
                yield \is_array($item) ? $item : [];
            }
        } catch (JsonMachineException $e) {
            throw new PriceSourceUnavailable(\sprintf('Unreadable Cardmarket file "%s".', basename($path)), previous: $e);
        }
    }

    private function logSkipped(string $path, int $skipped): void
    {
        if ($skipped > 0) {
            $this->logger->warning('pricing.skipped_entries {file}: {count} entries without a valid idProduct, name or idExpansion.', ['file' => basename($path), 'count' => $skipped]);
        }
    }

    private function lastNonBlankByte(string $path): string
    {
        $size = filesize($path);
        $handle = fopen($path, 'r');
        if (false === $size || false === $handle) {
            return '';
        }
        try {
            fseek($handle, max(0, $size - 64));
            $tail = rtrim((string) fread($handle, 64));
        } finally {
            fclose($handle);
        }

        return '' === $tail ? '' : $tail[-1];
    }
}
