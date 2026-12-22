<?php

declare(strict_types=1);

namespace App\Pricing\Application\Command;

use App\Catalog\Application\Query\GetPrintings;
use App\Catalog\Application\Query\PrintingView;
use App\Catalog\Domain\Exception\PrintingNotFound;
use App\Pricing\Domain\Exception\InvalidProductId;
use App\Pricing\Domain\Exception\MarketProductNotFound;
use App\Pricing\Domain\Port\MarketProductRepository;
use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Pricing\Domain\PriceMapping;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\QueryBus;
use App\Shared\Domain\Clock;

/**
 * An administrator decides which Cardmarket product prices a printing: the mapping becomes manual, and no
 * computation touches it any more.
 */
final readonly class MapPrintingManuallyHandler implements CommandHandler
{
    public function __construct(
        private QueryBus $queries,
        private MarketProductRepository $products,
        private PriceMappingRepository $mappings,
        private Clock $clock,
    ) {
    }

    /**
     * @throws PrintingNotFound      unknown printing
     * @throws MarketProductNotFound product absent from the product list of the printing's game
     */
    public function __invoke(MapPrintingManually $command): void
    {
        /** @var list<PrintingView> $views */
        $views = $this->queries->ask(new GetPrintings([$command->printingId]));
        $printing = $views[0] ?? throw new PrintingNotFound();

        try {
            $productId = ProductId::fromInt($command->productId);
        } catch (InvalidProductId) {
            throw new MarketProductNotFound();
        }
        if (!$this->products->exists($printing->game, $productId->toInt())) {
            throw new MarketProductNotFound();
        }

        $this->mappings->saveManual(PriceMapping::manual(
            $printing->printingId,
            $printing->setId,
            $printing->game,
            $productId,
            PriceVariant::from($command->variant),
            $this->clock->now(),
        ));
    }
}
