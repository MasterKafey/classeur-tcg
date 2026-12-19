<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http\Security;

use App\Identity\Application\Command\RecordLogin;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Identity\Presentation\Http\MeResponse;
use App\Shared\Application\CommandBus;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;

final readonly class LoginSuccessHandler implements AuthenticationSuccessHandlerInterface
{
    public function __construct(private CommandBus $commands)
    {
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): Response
    {
        $user = $token->getUser();
        \assert($user instanceof SecurityUser);

        $this->commands->dispatch(new RecordLogin($user->id()));

        return new JsonResponse(MeResponse::fromSecurityUser($user));
    }
}
