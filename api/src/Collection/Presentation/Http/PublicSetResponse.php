<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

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
        // may not use (Deptrac): both build the same payload with SetDetail::toPayload().
        #[OA\Property(ref: '#/components/schemas/SetDetailResponse')]
        public array $set,
        #[OA\Property(type: 'array', items: new OA\Items(ref: new Model(type: HoldingResponse::class)))]
        public array $holdings,
    ) {
    }

    public static function fromView(PublicSetView $view): self
    {
        return new self($view->set->toPayload(self::IMAGE_URL_PREFIX), array_map(HoldingResponse::fromView(...), $view->holdings));
    }
}
