<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

use App\Pricing\Domain\Port\MarketProductRepository;
use App\Shared\Application\QueryHandler;

/**
 * The Cardmarket products of an expansion, to pick one by hand; empty when the expansion has none.
 */
final readonly class ListExpansionProductsHandler implements QueryHandler
{
    public function __construct(private MarketProductRepository $products)
    {
    }

    /**
     * @return list<array{productId: int, name: string}>
     */
    public function __invoke(ListExpansionProducts $query): array
    {
        return $this->products->productsOfExpansion($query->game, $query->expansionId);
    }
}
