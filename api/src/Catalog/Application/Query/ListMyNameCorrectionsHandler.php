<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\NameCorrectionRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\QueryHandler;

/**
 * The proposals of one user, most recent first. The author is the caller: proposedByName stays null.
 */
final readonly class ListMyNameCorrectionsHandler implements QueryHandler
{
    private NameCorrectionViewFactory $views;

    public function __construct(
        private NameCorrectionRepository $corrections,
        CardRepository $cards,
        SetRepository $sets,
    ) {
        $this->views = new NameCorrectionViewFactory($cards, $sets);
    }

    /**
     * @return list<NameCorrectionView>
     */
    public function __invoke(ListMyNameCorrections $query): array
    {
        return $this->views->views($this->corrections->ofUser($query->userId));
    }
}
