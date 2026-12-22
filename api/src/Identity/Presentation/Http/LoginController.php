<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http;

use App\Shared\Presentation\Http\ProblemDoc;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Both endpoints are served by the firewall (json_login and logout): the actions below are never reached
 * and only exist to give the routes a name and an OpenAPI description.
 */
#[OA\Tag(name: 'Authentication')]
final readonly class LoginController
{
    #[Route('/api/auth/login', name: 'api_auth_login', methods: ['POST'])]
    #[OA\Post(summary: 'Sign in (opens a session cookie)')]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: LoginRequest::class)))]
    #[OA\Response(response: 200, description: 'Signed in.', content: new OA\JsonContent(ref: new Model(type: MeResponse::class)))]
    #[ProblemDoc(401, 'Wrong e-mail or password (invalid_credentials).')]
    #[ProblemDoc(403, 'Account not confirmed (email_not_confirmed) or blocked (account_blocked).')]
    #[ProblemDoc(429, 'Too many attempts (too_many_requests).')]
    public function login(): Response
    {
        throw new \LogicException('Handled by the json_login authenticator of the firewall.');
    }

    #[Route('/api/auth/logout', name: 'api_auth_logout', methods: ['POST'])]
    #[OA\Post(summary: 'Sign out (ends the session)')]
    #[OA\Response(response: 204, description: 'Signed out.')]
    public function logout(): Response
    {
        throw new \LogicException('Handled by the logout listener of the firewall.');
    }
}
