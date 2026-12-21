<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Domain\CorrectionStatus;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\NameCorrectionRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Identity\Application\Query\GetDisplayNames;
use App\Shared\Application\QueryBus;
use App\Shared\Application\QueryHandler;

final readonly class ListNameCorrectionsHandler implements QueryHandler
{
    public const PER_PAGE = 20;

    private NameCorrectionViewFactory $views;

    public function __construct(
        private NameCorrectionRepository $corrections,
        CardRepository $cards,
        SetRepository $sets,
        private QueryBus $queries,
    ) {
        $this->views = new NameCorrectionViewFactory($cards, $sets);
    }

    /**
     * @return array{items: list<NameCorrectionView>, total: int, page: int, perPage: 20}
     *
     * @throws \InvalidArgumentException for an unknown status
     */
    public function __invoke(ListNameCorrections $query): array
    {
        $status = null === $query->status
            ? null
            : (CorrectionStatus::tryFrom($query->status) ?? throw new \InvalidArgumentException('Unknown status.'));

        $result = $this->corrections->page($status, $query->page, self::PER_PAGE);

        $authors = [];
        foreach ($result['items'] as $correction) {
            if (null !== $correction->proposedBy()) {
                $authors[$correction->proposedBy()] = true;
            }
        }
        /** @var array<string, string> $names */
        $names = [] === $authors ? [] : $this->queries->ask(new GetDisplayNames(array_map('strval', array_keys($authors))));

        return [
            'items' => $this->views->views($result['items'], $names),
            'total' => $result['total'],
            'page' => $query->page,
            'perPage' => self::PER_PAGE,
        ];
    }
}
