<?php

declare(strict_types=1);

namespace App\Collection\Application\Exception;

/**
 * A public profile, or one of its sets, that this visitor may not see (not_found). Private, unknown, pending,
 * blocked, unfollowed or not ready: the reason is never told apart.
 */
final class PublicProfileNotFound extends \DomainException
{
}
