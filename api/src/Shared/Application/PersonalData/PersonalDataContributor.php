<?php

declare(strict_types=1);

namespace App\Shared\Application\PersonalData;

/**
 * A bounded context's share of a user's personal data export (GDPR). Tagged "app.personal_data".
 */
interface PersonalDataContributor
{
    /**
     * Key under which the data appears in the export.
     */
    public function key(): string;

    /**
     * @return array<array-key, mixed> an object, or a list when the context only has one kind of record
     */
    public function export(string $userId): array;
}
