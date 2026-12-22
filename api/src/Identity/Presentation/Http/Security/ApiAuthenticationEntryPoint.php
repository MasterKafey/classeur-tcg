<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http\Security;

use App\Shared\Presentation\Http\Problem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Answers an anonymous request to a protected endpoint with 401 (no redirect to a login page).
 */
final class ApiAuthenticationEntryPoint implements AuthenticationEntryPointInterface
{
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return Problem::response(401, 'unauthenticated', 'Authentication required.');
    }
}
