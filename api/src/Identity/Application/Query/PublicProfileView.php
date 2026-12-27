<?php

declare(strict_types=1);

namespace App\Identity\Application\Query;

/**
 * What a visitor may know of an account: never its e-mail nor any other private data.
 */
final readonly class PublicProfileView
{
    public function __construct(
        public string $userId,
        public string $handle,
        public string $displayName,
        public string $cardLanguage,
    ) {
    }
}
