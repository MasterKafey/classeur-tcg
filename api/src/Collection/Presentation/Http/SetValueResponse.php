<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Query\SetValueView;

/**
 * One set of the collection value (its OpenAPI schema is described inline by CollectionValueResponse).
 */
final readonly class SetValueResponse
{
    private function __construct(
        public string $setId,
        public int $valueCents,
        public int $pricedCopies,
        public int $unpricedCopies,
    ) {
    }

    public static function fromView(SetValueView $view): self
    {
        return new self($view->setId, $view->valueCents, $view->pricedCopies, $view->unpricedCopies);
    }
}
