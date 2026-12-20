<?php

declare(strict_types=1);

namespace App\Tests\Functional\Collection;

use App\Collection\Domain\BatchId;
use App\Tests\Functional\Catalog\CatalogApiTestCase;

/**
 * Collection writes against the fixture catalogue (DEMO1: 001 C, 002 C, 003 R, 004 SR, 005 C/UR, 006 UR/SCR…).
 */
abstract class CollectionApiTestCase extends CatalogApiTestCase
{
    protected const QUICK_ENTRIES = '/api/collection/quick-entries';
    protected const ADJUSTMENTS = '/api/collection/adjustments';
    protected const BATCHES = '/api/collection/batches';

    /**
     * @return array<string, mixed> the answer
     */
    protected function quickEntry(string $setId, string $text, string $language = 'fr', ?string $clientRequestId = null): array
    {
        return $this->postJson(self::QUICK_ENTRIES, [
            'setId' => $setId,
            'language' => $language,
            'text' => $text,
            'clientRequestId' => $clientRequestId ?? BatchId::generate()->toString(),
        ]);
    }

    /**
     * @return array<string, mixed> the answer
     */
    protected function adjust(string $printingId, int $delta, string $language = 'fr', ?string $clientRequestId = null): array
    {
        return $this->postJson(self::ADJUSTMENTS, [
            'printingId' => $printingId,
            'language' => $language,
            'delta' => $delta,
            'clientRequestId' => $clientRequestId ?? BatchId::generate()->toString(),
        ]);
    }

    /**
     * @return array<string, mixed> the answer
     */
    protected function undo(string $batchId): array
    {
        return $this->postJson(self::BATCHES.'/'.$batchId.'/undo');
    }

    /**
     * The printing a one-line quick-entry text names (read by the catalogue, nothing recorded).
     */
    protected function printingOf(string $setId, string $text): string
    {
        $body = $this->postJson('/api/catalog/sets/'.$setId.'/quick-entry', ['text' => $text]);
        self::assertResponseStatusCodeSame(200);
        self::assertIsArray($body['lines']);
        self::assertCount(1, $body['lines']);
        self::assertIsArray($body['lines'][0]);
        $printingId = $body['lines'][0]['printingId'];
        self::assertIsString($printingId);

        return $printingId;
    }

    /**
     * @return list<array{printingId: mixed, language: mixed, quantity: mixed}>
     */
    protected function holdingsOf(string $setId): array
    {
        $this->client->request('GET', '/api/collection/sets/'.$setId.'/holdings');
        self::assertResponseStatusCodeSame(200);

        /** @var list<array{printingId: mixed, language: mixed, quantity: mixed}> */
        return $this->responseList();
    }

    protected function quantityOf(string $setId, string $printingId, string $language): int
    {
        foreach ($this->holdingsOf($setId) as $holding) {
            if ($holding['printingId'] === $printingId && $holding['language'] === $language) {
                self::assertIsInt($holding['quantity']);

                return $holding['quantity'];
            }
        }

        return 0;
    }

    /**
     * @param array<string, mixed> $batch
     */
    protected static function idOf(array $batch): string
    {
        self::assertIsString($batch['id'] ?? null);

        return $batch['id'];
    }
}
