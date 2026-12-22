<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Logging;

use App\Pricing\Application\Port\PricingLogger;
use Psr\Log\LoggerInterface;

final readonly class PsrPricingLogger implements PricingLogger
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
}
