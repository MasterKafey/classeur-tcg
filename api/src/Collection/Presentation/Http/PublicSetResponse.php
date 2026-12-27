<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Catalog\Application\Query\SetDetail;
use App\Collection\Application\Query\PublicSetView;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * A set of a public profile: the catalogue detail (same shape as GET /api/catalog/sets/{id}) and the owner's holdings.
 */
#[OA\Schema(schema: 'PublicSetResponse', required: ['set', 'holdings'])]
final readonly class PublicSetResponse
{
    private const IMAGE_URL_PREFIX = '/api/catalog/images/';

    /**
     * @param array<string, mixed>  $set
     * @param list<HoldingResponse> $holdings
     */
    private function __construct(
        // The schema is the catalogue's; its PHP class belongs to Catalog's Presentation layer, which Collection
        // may not use (Deptrac): the same shape is built here from the SetDetail read model.
        #[OA\Property(ref: '#/components/schemas/SetDetailResponse')]
        public array $set,
        #[OA\Property(type: 'array', items: new OA\Items(ref: new Model(type: HoldingResponse::class)))]
        public array $holdings,
    ) {
    }

    public static function fromView(PublicSetView $view): self
    {
        return new self(self::set($view->set), array_map(HoldingResponse::fromView(...), $view->holdings));
    }

    /**
     * @return array<string, mixed>
     */
    private static function set(SetDetail $detail): array
    {
        $summary = $detail->summary;

        return [
            'id' => $summary->id,
            'game' => $summary->game,
            'code' => $summary->code,
            'name' => $summary->name,
            'releaseDate' => $summary->releaseDate,
            'declaredCardCount' => $summary->declaredCardCount,
            'status' => $summary->status,
            'cards' => array_map(static function (array $card): array {
                $imageKey = $card['imageKey'];
                unset($card['imageKey']);
                $card['imageUrl'] = self::imageUrl($imageKey);
                $card['printings'] = array_map(static function (array $printing): array {
                    $printingKey = $printing['imageKey'];
                    unset($printing['imageKey']);
                    $printing['imageUrl'] = self::imageUrl($printingKey);

                    return $printing;
                }, $card['printings']);

                return $card;
            }, $detail->cards),
        ];
    }

    private static function imageUrl(?string $imageKey): ?string
    {
        return null === $imageKey ? null : self::IMAGE_URL_PREFIX.$imageKey;
    }
}
