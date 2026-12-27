<?php

declare(strict_types=1);

namespace App\Shared\Application;

/**
 * The authenticated user of the current request, as seen by every context: only its identifier
 * (an opaque UUID string). Implemented by Identity over the security layer.
 */
interface CurrentUser
{
    /**
     * @throws \LogicException when nobody is authenticated
     */
    public function id(): string;

    /**
     * The identifier of the authenticated user, null when nobody is (on a route open to visitors).
     */
    public function idIfAuthenticated(): ?string;
}
