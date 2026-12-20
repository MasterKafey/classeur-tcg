<?php

declare(strict_types=1);

namespace App\Pricing\Application\Port;

/**
 * What the price refresh reports for the operators (the Application layer does not know the framework logger).
 */
interface PricingLogger
{
    /** @param array<string, scalar|null> $context */
    public function info(string $message, array $context = []): void;

    /** @param array<string, scalar|null> $context */
    public function warning(string $message, array $context = []): void;
}
