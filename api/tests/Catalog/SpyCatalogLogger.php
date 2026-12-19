<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Application\Port\CatalogLogger;

final class SpyCatalogLogger implements CatalogLogger
{
    /** @var list<array{level: string, message: string, context: array<string, scalar|null>}> */
    public array $entries = [];

    public function info(string $message, array $context = []): void
    {
        $this->entries[] = ['level' => 'info', 'message' => $message, 'context' => $context];
    }

    public function warning(string $message, array $context = []): void
    {
        $this->entries[] = ['level' => 'warning', 'message' => $message, 'context' => $context];
    }

    /** @return list<array{level: string, message: string, context: array<string, scalar|null>}> */
    public function warnings(): array
    {
        return array_values(array_filter($this->entries, static fn (array $entry): bool => 'warning' === $entry['level']));
    }
}
