<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Query\FollowedSetView;
use App\Collection\Application\Query\PublicProfileSetsView;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * What anybody may see of a public profile: never the e-mail, the value, the prices or the entry history.
 */
#[OA\Schema(schema: 'PublicProfileResponse', required: ['handle', 'displayName', 'cardLanguage', 'followedSets'])]
final readonly class PublicProfileResponse
{
    /**
     * @param list<PublicProfileSetResponse> $followedSets
     */
    private function __construct(
        #[OA\Property(example: 'etoily')]
        public string $handle,
        #[OA\Property(example: 'Etoily')]
        public string $displayName,
        #[OA\Property(description: 'The language the owner reads card names in.', enum: ['fr', 'en', 'de', 'it', 'es', 'pt'], example: 'fr')]
        public string $cardLanguage,
        #[OA\Property(description: 'Sorted by name, as the owner sees them.', type: 'array', items: new OA\Items(ref: new Model(type: PublicProfileSetResponse::class)))]
        public array $followedSets,
    ) {
    }

    public static function fromView(PublicProfileSetsView $view): self
    {
        return new self(
            $view->profile->handle,
            $view->profile->displayName,
            $view->profile->cardLanguage,
            array_map(
                static fn (FollowedSetView $set): PublicProfileSetResponse => PublicProfileSetResponse::fromView($set, $view->progress[$set->set->id] ?? null),
                $view->followedSets,
            ),
        );
    }
}
