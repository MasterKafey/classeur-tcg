<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine\Entity;

use App\Catalog\Domain\Printing;

/**
 * Table catalog_printing_image: the image of a printing. Written with SQL (DbalPrintingImageRepository);
 * this class only describes the table to the schema tool.
 */
final readonly class PrintingImageRow
{
    public function __construct(
        public Printing $printing,
        public ?string $imageKey,
        public ?\DateTimeImmutable $attemptedAt,
    ) {
    }
}
