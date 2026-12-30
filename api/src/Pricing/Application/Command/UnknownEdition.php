<?php

declare(strict_types=1);

namespace App\Pricing\Application\Command;

/**
 * The edition given for a set link is not a separate edition declared by the pricing module of the set's game
 * (unknown_edition).
 */
final class UnknownEdition extends \DomainException
{
}
