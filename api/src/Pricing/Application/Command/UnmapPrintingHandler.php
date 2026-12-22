<?php

declare(strict_types=1);

namespace App\Pricing\Application\Command;

use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Shared\Application\CommandHandler;

/**
 * Removes the manual mapping of a printing (idempotent): the next refresh computes it again.
 */
final readonly class UnmapPrintingHandler implements CommandHandler
{
    public function __construct(private PriceMappingRepository $mappings)
    {
    }

    public function __invoke(UnmapPrinting $command): void
    {
        $this->mappings->removeManual($command->printingId);
    }
}
