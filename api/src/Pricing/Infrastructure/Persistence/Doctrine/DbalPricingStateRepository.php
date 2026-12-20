<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Persistence\Doctrine;

use App\Pricing\Domain\Port\PricingStateRepository;

final class DbalPricingStateRepository implements PricingStateRepository
{
    use DbalConnection;

    #[\Override]
    public function productsLoadedAt(string $game): ?\DateTimeImmutable
    {
        $value = $this->connection()->fetchOne('SELECT products_loaded_at FROM pricing_game_state WHERE game = :game', ['game' => $game]);

        if (!\is_string($value)) {
            return null;
        }

        return new \DateTimeImmutable($value);
    }

    #[\Override]
    public function markProductsLoaded(string $game, \DateTimeImmutable $at): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO pricing_game_state (game, products_loaded_at) VALUES (:game, :at)
             ON CONFLICT (game) DO UPDATE SET products_loaded_at = EXCLUDED.products_loaded_at',
            ['game' => $game, 'at' => $at->format('Y-m-d H:i:sP')],
        );
    }
}
