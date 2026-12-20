<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Collection\Application\Exception\InvalidDays;
use App\Collection\Domain\Port\HoldingRepository;
use App\Pricing\Application\Query\GetValueHistory;
use App\Pricing\Application\Query\ValuePoint;
use App\Shared\Application\QueryBus;
use App\Shared\Application\QueryHandler;
use App\Shared\Domain\Clock;

final readonly class GetCollectionValueHistoryHandler implements QueryHandler
{
    public const int MIN_DAYS = 7;
    public const int MAX_DAYS = 365;

    public function __construct(
        private HoldingRepository $holdings,
        private QueryBus $queries,
        private Clock $clock,
    ) {
    }

    /**
     * @return list<ValuePoint> by ascending date
     *
     * @throws InvalidDays days outside 7..365
     */
    public function __invoke(GetCollectionValueHistory $query): array
    {
        if ($query->days < self::MIN_DAYS || $query->days > self::MAX_DAYS) {
            throw new InvalidDays();
        }

        $quantities = array_map(
            static fn (array $holding): int => $holding['quantity'],
            $this->holdings->quantitiesByPrinting($query->userId, $query->setId),
        );
        if ([] === $quantities) {
            return [];
        }

        /** @var list<ValuePoint> */
        return $this->queries->ask(new GetValueHistory($quantities, $this->clock->now()->modify('-'.$query->days.' days')));
    }
}
