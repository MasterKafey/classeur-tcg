<?php

declare(strict_types=1);

namespace App\Identity\Application\Query;

/**
 * The profile behind a handle, if this visitor may see it: the account is active and its profile public,
 * or the visitor is its owner (preview of a private profile). Otherwise null, whatever the reason.
 */
final readonly class FindPublicProfile
{
    public function __construct(
        public string $handle,
        public ?string $viewerId,
    ) {
    }
}
