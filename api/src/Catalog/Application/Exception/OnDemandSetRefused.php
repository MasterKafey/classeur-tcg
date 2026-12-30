<?php

declare(strict_types=1);

namespace App\Catalog\Application\Exception;

use App\Shared\Domain\DomainException;

/** The set cannot be added: $reason is one of the OnDemandSetRules codes (too_many_cards, no_cards, unfit_code). */
final class OnDemandSetRefused extends DomainException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('The set cannot be added: '.$reason.'.');
    }
}
