<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http\Security;

use App\Identity\Infrastructure\Security\AccountBlockedException;
use App\Identity\Infrastructure\Security\AccountNotConfirmedException;
use App\Shared\Presentation\Http\Problem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;

final class LoginFailureHandler implements AuthenticationFailureHandlerInterface
{
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return match (true) {
            $exception instanceof AccountNotConfirmedException => Problem::response(403, 'email_not_confirmed', 'The email address is not confirmed yet.'),
            $exception instanceof AccountBlockedException => Problem::response(403, 'account_blocked', 'This account is blocked.'),
            $exception instanceof TooManyLoginAttemptsAuthenticationException => Problem::response(429, 'too_many_requests', 'Too many login attempts.'),
            default => Problem::response(401, 'invalid_credentials', 'Invalid credentials.'),
        };
    }
}
