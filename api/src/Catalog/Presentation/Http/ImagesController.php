<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http;

use App\Catalog\Application\Port\ImageStorage;
use App\Shared\Presentation\Http\ProblemDoc;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Serves the card and printing images kept by the API. The path is strictly validated by the route requirements
 * (no traversal is possible), then once more by the storage. Open without a session (see access_control): images
 * are catalogue data, shown on public profiles too.
 */
#[OA\Tag(name: 'Catalogue')]
final readonly class ImagesController
{
    public function __construct(private ImageStorage $storage)
    {
    }

    #[Route(
        '/api/catalog/images/{game}/{setCode}/{file}',
        name: 'api_catalog_image',
        requirements: ['game' => '[a-z0-9-]{2,20}', 'setCode' => '[A-Z0-9-]{1,12}', 'file' => '[A-Za-z0-9-]{1,16}\.jpg'],
        methods: ['GET'],
    )]
    #[OA\Get(summary: 'A card or printing image (JPEG)', description: 'Open without a session.', security: [])]
    #[OA\Parameter(name: 'game', in: 'path', required: true, schema: new OA\Schema(type: 'string', pattern: '^[a-z0-9-]{2,20}$'))]
    #[OA\Parameter(name: 'setCode', in: 'path', required: true, schema: new OA\Schema(type: 'string', pattern: '^[A-Z0-9-]{1,12}$'))]
    #[OA\Parameter(name: 'file', in: 'path', required: true, schema: new OA\Schema(type: 'string', pattern: '^[A-Za-z0-9-]{1,16}\.jpg$'))]
    #[OA\Response(response: 200, description: 'The image.', content: new OA\MediaType(mediaType: 'image/jpeg', schema: new OA\Schema(type: 'string', format: 'binary')))]
    #[ProblemDoc(404, 'Unknown or invalid image path (not_found).')]
    public function __invoke(string $game, string $setCode, string $file): BinaryFileResponse
    {
        $path = $this->storage->absolutePath($game.'/'.$setCode.'/'.$file);
        if (null === $path) {
            throw new NotFoundHttpException();
        }

        $response = new BinaryFileResponse($path, 200, ['Content-Type' => 'image/jpeg', 'X-Content-Type-Options' => 'nosniff'], false);
        $response->setPrivate();
        $response->setMaxAge(604800);

        return $response;
    }

    /**
     * Anything else under the images prefix: a 404 problem+json, to visitors as to signed-in users.
     */
    #[Route('/api/catalog/images/{path}', name: 'api_catalog_image_invalid', requirements: ['path' => '.+'], methods: ['GET'], priority: -10)]
    public function invalid(string $path): never
    {
        throw new NotFoundHttpException();
    }
}
