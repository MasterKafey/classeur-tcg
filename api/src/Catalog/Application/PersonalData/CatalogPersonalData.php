<?php

declare(strict_types=1);

namespace App\Catalog\Application\PersonalData;

use App\Catalog\Application\Query\NameCorrectionView;
use App\Catalog\Application\Query\NameCorrectionViewFactory;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\NameCorrectionRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\PersonalData\PersonalDataContributor;

/**
 * The name proposals of the user, most recent first, described with the card (set code, number).
 */
final readonly class CatalogPersonalData implements PersonalDataContributor
{
    private NameCorrectionViewFactory $views;

    public function __construct(
        private NameCorrectionRepository $corrections,
        CardRepository $cards,
        SetRepository $sets,
    ) {
        $this->views = new NameCorrectionViewFactory($cards, $sets);
    }

    public function key(): string
    {
        return 'nameCorrections';
    }

    public function export(string $userId): array
    {
        return array_map(
            static fn (NameCorrectionView $view): array => [
                'cardId' => $view->cardId,
                'setCode' => $view->setCode,
                'cardNumber' => $view->cardNumber,
                'language' => $view->language,
                'proposedName' => $view->proposedName,
                'status' => $view->status,
                'proposedAt' => $view->proposedAt,
                'decidedAt' => $view->decidedAt,
            ],
            $this->views->views($this->corrections->ofUser($userId)),
        );
    }
}
