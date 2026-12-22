<?php

declare(strict_types=1);

namespace App\LegacyImport\Application;

/**
 * The import cannot start (no Classeur account, account not confirmed, old account ambiguous or unknown).
 * Raised before anything is written; the message is meant for the person running the command.
 */
final class ImportRefused extends \RuntimeException
{
}
