<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

/**
 * A null field is left untouched.
 */
final readonly class UpdateProfile
{
    public function __construct(
        public string $userId,
        public ?string $displayName,
        public ?string $cardLanguage,
        public ?string $handle = null,
        public ?bool $profilePublic = null,
    ) {
    }
}
