<?php

declare(strict_types=1);

namespace App\Catalog\Application\Port;

/**
 * What the synchronisation reports for the operators (the Application layer does not know the framework logger).
 */
interface CatalogLogger
{
    /** @param array<string, scalar|null> $context */
    public function info(string $message, array $context = []): void;

    /** @param array<string, scalar|null> $context */
    public function warning(string $message, array $context = []): void;

    /** @param array<string, scalar|null> $context */
    public function error(string $message, array $context = [], ?\Throwable $exception = null): void;
}
