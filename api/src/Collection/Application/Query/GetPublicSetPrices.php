<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

/**
 * The latest Cardmarket price of each printing of a set followed by the owner of a visible profile (answered with the
 * Pricing SetPrices, or PublicProfileNotFound). Per printing only: never a total, a value or a history.
 */
final readonly class GetPublicSetPrices
{
    public function __construct(
        public string $handle,
        public string $setId,
        /** The signed-in visitor, null without a session: the owner sees their profile even private. */
        public ?string $viewerId,
    ) {
    }
}
