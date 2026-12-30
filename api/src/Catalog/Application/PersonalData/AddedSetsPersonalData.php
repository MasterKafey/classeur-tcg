<?php

declare(strict_types=1);

namespace App\Catalog\Application\PersonalData;

use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
use App\Shared\Application\PersonalData\PersonalDataContributor;

/**
 * The sets the user added to the catalogue from Yugipedia, by game then code.
 */
final readonly class AddedSetsPersonalData implements PersonalDataContributor
{
    public function __construct(private SetRepository $sets)
    {
    }

    public function key(): string
    {
        return 'addedSets';
    }

    public function export(string $userId): array
    {
        return array_map(
            static fn (Set $set): array => [
                'setId' => $set->id()->toString(),
                'game' => $set->game()->toString(),
                'code' => $set->printedCode(),
                'name' => $set->name(),
                'region' => $set->region(),
                'source' => $set->origin()->value,
                'reference' => $set->sourceRef(),
            ],
            $this->sets->addedBy($userId),
        );
    }
}
