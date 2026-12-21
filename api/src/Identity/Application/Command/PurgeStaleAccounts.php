<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

/**
 * Daily clean-up: tokens expired for more than 24 hours, and accounts never confirmed 7 days after their creation.
 * Handled by PurgeStaleAccountsHandler, which returns a PurgeReport.
 */
final readonly class PurgeStaleAccounts
{
}
