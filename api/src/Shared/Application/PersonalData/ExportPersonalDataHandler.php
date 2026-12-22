<?php

declare(strict_types=1);

namespace App\Shared\Application\PersonalData;

use App\Shared\Application\QueryHandler;

final readonly class ExportPersonalDataHandler implements QueryHandler
{
    /**
     * @param iterable<PersonalDataContributor> $contributors
     */
    public function __construct(private iterable $contributors)
    {
    }

    /**
     * @return array<string, array<array-key, mixed>>
     */
    public function __invoke(ExportPersonalData $query): array
    {
        $export = [];
        foreach ($this->contributors as $contributor) {
            $export[$contributor->key()] = $contributor->export($query->userId);
        }

        return $export;
    }
}
