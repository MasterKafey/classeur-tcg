<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

/**
 * The profile behind a handle and the sets its owner follows, as a visitor may see them (answered with a
 * PublicProfileSetsView, or PublicProfileNotFound).
 */
final readonly class GetPublicProfile
{
    public function __construct(
        public string $handle,
        /** The signed-in visitor, null without a session: the owner sees their profile even private. */
        public ?string $viewerId,
    ) {
    }
}
