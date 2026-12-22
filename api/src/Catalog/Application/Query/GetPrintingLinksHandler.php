<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Application\Port\GameRegistry;
use App\Catalog\Domain\Exception\InvalidMarketLanguage;
use App\Catalog\Domain\Exception\PrintingNotFound;
use App\Catalog\Domain\MarketLinkInput;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\PrintingId;
use App\Catalog\Domain\Rarity;
use App\Shared\Application\QueryHandler;

/**
 * The marketplace links of one printing, in one of the supported languages. The English name is searched on the
 * marketplaces, the first available name when the card has none.
 */
final readonly class GetPrintingLinksHandler implements QueryHandler
{
    public function __construct(
        private CardRepository $cards,
        private GameRegistry $games,
    ) {
    }

    /**
     * @throws InvalidMarketLanguage
     * @throws PrintingNotFound
     */
    public function __invoke(GetPrintingLinks $query): PrintingLinks
    {
        if (!\in_array($query->language, MarketLinkInput::LANGUAGES, true)) {
            throw new InvalidMarketLanguage();
        }

        try {
            $id = PrintingId::fromString($query->printingId);
        } catch (\InvalidArgumentException) {
            throw new PrintingNotFound();
        }
        $details = $this->cards->printingDetails([$id])[0] ?? throw new PrintingNotFound();

        $rules = $this->games->get($details->game)->rules();
        $rarity = null;
        foreach ($rules->rarities() as $candidate) {
            if ($candidate->code->equals($details->rarityCode)) {
                $rarity = $candidate;
                break;
            }
        }
        $rarity ??= Rarity::unknown($details->game, $details->rarityCode, null);

        $names = $details->cardNames;
        $name = $names->get('en') ?? (array_values($names->toArray())[0] ?? '');

        $links = $rules->marketLinks(new MarketLinkInput($details->setCode, $details->number, $name, $query->language, $rarity));

        return new PrintingLinks($links->cardmarketUrl, $links->ebayUrl);
    }
}
