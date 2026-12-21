<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

/**
 * An administrator accepts a proposal: the card takes the proposed name, or $name when the administrator adjusts it.
 */
final readonly class AcceptNameCorrection
{
    public function __construct(
        public string $correctionId,
        public string $adminId,
        public ?string $name = null,
    ) {
    }
}
