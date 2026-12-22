<?php

declare(strict_types=1);

namespace App\LegacyImport\Application\Port;

/**
 * The address of the old database (LEGACY_DATABASE_URL, api/.env.local) is not set.
 */
final class LegacySourceNotConfigured extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct("LEGACY_DATABASE_URL n'est pas défini : renseigne l'adresse de l'ancienne base dans api/.env.local.");
    }
}
