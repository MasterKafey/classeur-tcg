<?php

declare(strict_types=1);

namespace App\Catalog\Application\Exception;

use App\Shared\Domain\DomainException;

/** The catalogue already holds the set: $setId. */
final class OnDemandSetExists extends DomainException
{
    public function __construct(public readonly string $setId)
    {
        parent::__construct('The set is already in the catalogue.');
    }
}
