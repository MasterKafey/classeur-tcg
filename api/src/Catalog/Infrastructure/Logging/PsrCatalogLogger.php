<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Logging;

use App\Catalog\Application\Port\CatalogLogger;
use Psr\Log\LoggerInterface;

final readonly class PsrCatalogLogger implements CatalogLogger
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function info(string $message, array $context = []): void
    {
        $this->logger->info($message, $context);
    }

    public function warning(string $message, array $context = []): void
    {
        $this->logger->warning($message, $context);
    }

    public function error(string $message, array $context = [], ?\Throwable $exception = null): void
    {
        $this->logger->error($message, null === $exception ? $context : [...$context, 'exception' => $exception]);
    }
}
