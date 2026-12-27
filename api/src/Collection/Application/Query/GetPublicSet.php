<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

/**
 * A set followed by the owner of a visible profile, with what the owner holds of it (answered with a
 * PublicSetView, or PublicProfileNotFound).
 */
final readonly class GetPublicSet
{
    public function __construct(
        public string $handle,
        public string $setId,
        /** The signed-in visitor, null without a session: the owner sees their profile even private. */
        public ?string $viewerId,
    ) {
    }
}
