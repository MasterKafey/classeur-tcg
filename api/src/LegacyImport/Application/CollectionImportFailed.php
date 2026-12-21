<?php

declare(strict_types=1);

namespace App\LegacyImport\Application;

use App\Collection\Domain\Exception\InvalidDelta;
use App\Collection\Domain\Exception\InvalidLanguage;
use App\Collection\Domain\Exception\PrintingNotFound;
use App\Collection\Domain\Exception\QuantityLimitReached;

/**
 * Collection refused the holdings of the old site (all or nothing: none was added). The message says why, for the
 * person running the command.
 */
final class CollectionImportFailed extends \RuntimeException
{
    public static function because(\Throwable $refusal): self
    {
        $reason = match (true) {
            $refusal instanceof QuantityLimitReached => "une quantité dépasserait le plafond d'exemplaires d'une version.",
            $refusal instanceof PrintingNotFound => 'une version est inconnue du catalogue.',
            $refusal instanceof InvalidDelta => 'une quantité est nulle ou négative.',
            $refusal instanceof InvalidLanguage => 'une langue est invalide.',
            '' !== $refusal->getMessage() => $refusal->getMessage(),
            default => (new \ReflectionClass($refusal))->getShortName().'.',
        };

        return new self($reason, previous: $refusal);
    }
}
