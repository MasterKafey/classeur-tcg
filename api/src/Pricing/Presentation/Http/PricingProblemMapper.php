<?php

declare(strict_types=1);

namespace App\Pricing\Presentation\Http;

use App\Pricing\Application\Command\UnknownEdition;
use App\Pricing\Application\Exception\InvalidDays;
use App\Pricing\Domain\Exception\InvalidSetMarketLink;
use App\Pricing\Domain\Exception\MarketProductNotFound;
use App\Shared\Presentation\Http\ExceptionProblemMapper;
use App\Shared\Presentation\Http\Problem;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * problem+json translation of the Pricing exceptions. The Catalog exceptions raised through its contract
 * (unknown printing or set) are translated by the Catalog mapper. PriceSourceUnavailable never reaches a
 * request: the source is only called by a worker or the console.
 */
final readonly class PricingProblemMapper implements ExceptionProblemMapper
{
    public function toProblem(\Throwable $error): ?JsonResponse
    {
        return match (true) {
            $error instanceof MarketProductNotFound => Problem::response(404, 'market_product_not_found', 'Cardmarket product not found.'),
            $error instanceof InvalidDays => Problem::response(422, 'invalid_days', 'The period must be between 7 and 730 days.'),
            $error instanceof InvalidSetMarketLink => Problem::violation('expansionId', 'invalid_expansion_id'),
            $error instanceof UnknownEdition => Problem::response(422, 'unknown_edition', 'This edition is not a separate edition of the game.'),
            default => null,
        };
    }
}
