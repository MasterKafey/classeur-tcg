<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http;

use App\Identity\Infrastructure\Security\SecurityUser;
use App\Shared\Presentation\Http\ProblemDoc;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[OA\Tag(name: 'Authentication')]
final readonly class MeController
{
    #[Route('/api/me', name: 'api_me', methods: ['GET'])]
    #[OA\Get(summary: 'Profile of the signed-in user')]
    #[OA\Response(response: 200, description: 'The signed-in user.', content: new OA\JsonContent(ref: new Model(type: MeResponse::class)))]
    #[ProblemDoc(401, 'Not signed in (unauthenticated).')]
    public function __invoke(#[CurrentUser] SecurityUser $user): JsonResponse
    {
        return new JsonResponse(MeResponse::fromSecurityUser($user));
    }
}
