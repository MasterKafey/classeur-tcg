<?php

declare(strict_types=1);

namespace App\Tests\Pricing;

use App\Pricing\Application\Port\PricingLogger;

final class SpyPricingLogger implements PricingLogger
{
    /** @var list<array{level: string, message: string, context: array<string, scalar|null>}> */
    public array $lines = [];

    public function info(string $message, array $context = []): void
    {
        $this->lines[] = ['level' => 'info', 'message' => $message, 'context' => $context];
    }

    public function warning(string $message, array $context = []): void
    {
        $this->lines[] = ['level' => 'warning', 'message' => $message, 'context' => $context];
    }

    /**
     * @return list<array<string, scalar|null>> the contexts of the lines with that message, in order
     */
    public function contextsOf(string $message): array
    {
        $contexts = [];
        foreach ($this->lines as $line) {
            if ($line['message'] === $message) {
                $contexts[] = $line['context'];
            }
        }

        return $contexts;
    }
}
