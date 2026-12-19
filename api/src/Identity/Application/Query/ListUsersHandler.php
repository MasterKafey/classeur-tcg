<?php

declare(strict_types=1);

namespace App\Identity\Application\Query;

use App\Identity\Domain\Port\UserRepository;
use App\Shared\Application\QueryHandler;

final readonly class ListUsersHandler implements QueryHandler
{
    public const PER_PAGE = 20;

    public function __construct(private UserRepository $users)
    {
    }

    /**
     * @return array{items: list<UserView>, total: int, page: positive-int, perPage: int}
     */
    public function __invoke(ListUsers $query): array
    {
        $result = $this->users->search($query->q, $query->page, self::PER_PAGE);

        return [
            'items' => array_map(UserView::fromUser(...), $result['items']),
            'total' => $result['total'],
            'page' => $query->page,
            'perPage' => self::PER_PAGE,
        ];
    }
}
