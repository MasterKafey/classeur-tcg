<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http;

use App\Identity\Application\Command\ChangePassword;
use App\Identity\Application\Command\DeleteAccount;
use App\Identity\Application\Command\UpdateProfile;
use App\Identity\Domain\Exception\InvalidPassword;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Identity\Infrastructure\Security\SecurityUserProvider;
use App\Identity\Presentation\Http\Security\LoginSuccessHandler;
use App\Shared\Application\CommandBus;
use App\Shared\Application\PersonalData\ExportPersonalData;
use App\Shared\Application\QueryBus;
use App\Shared\Presentation\Http\Problem;
use App\Shared\Presentation\Http\ProblemDoc;
use App\Shared\Presentation\Http\RequestBody;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[OA\Tag(name: 'Account')]
final readonly class AccountController
{
    private const FIREWALL = 'main';

    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private Security $security,
        private SecurityUserProvider $userProvider,
        private RateLimiterFactoryInterface $currentPasswordLimiter,
        private RateLimiterFactoryInterface $handleChangeLimiter,
    ) {
    }

    private function limitPasswordChecks(Request $request, SecurityUser $user): void
    {
        $this->currentPasswordLimiter->create($user->id().':'.$request->getClientIp())->consume()->ensureAccepted();
    }

    #[Route('/api/me', name: 'api_me_update', methods: ['PATCH'])]
    #[OA\Patch(summary: 'Update the profile', description: 'Absent fields are left untouched. Changing the handle takes effect at once: the old profile address stops answering and the old handle is free for anyone.')]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
        new OA\Property(property: 'displayName', type: 'string', minLength: 2, maxLength: 40, example: 'Jeanne'),
        new OA\Property(property: 'cardLanguage', type: 'string', enum: ['fr', 'en', 'de', 'it', 'es', 'pt']),
        new OA\Property(property: 'handle', type: 'string', pattern: '^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$', minLength: 3, maxLength: 30, example: 'jean-dupont'),
        new OA\Property(property: 'profilePublic', type: 'boolean'),
    ]))]
    #[OA\Response(response: 200, description: 'The updated profile.', content: new OA\JsonContent(ref: new Model(type: MeResponse::class)))]
    #[ProblemDoc(401, 'Not signed in (unauthenticated).')]
    #[ProblemDoc(409, 'The handle is used by another account (handle_taken).')]
    #[ProblemDoc(422, 'Invalid field (violations: invalid_display_name, invalid_card_language, invalid_handle).')]
    #[ProblemDoc(429, 'Too many handle changes (too_many_requests).')]
    public function update(Request $request, #[CurrentUser] SecurityUser $user): JsonResponse
    {
        $body = RequestBody::fromRequest($request);
        $handle = $body->optionalString('handle');
        if (null !== $handle && $handle !== $user->handle()) {
            // Counted on every attempt to change it, valid or not.
            $this->handleChangeLimiter->create($user->id())->consume()->ensureAccepted();
        }
        $this->commands->dispatch(new UpdateProfile(
            $user->id(),
            $body->optionalString('displayName'),
            $body->optionalString('cardLanguage'),
            $handle,
            $body->bool('profilePublic'),
        ));

        return new JsonResponse(MeResponse::fromSecurityUser($this->userProvider->refreshUser($user)));
    }

    #[Route('/api/me/password', name: 'api_me_password', methods: ['POST'])]
    #[OA\Post(summary: 'Change the password', description: 'Ends every other session of the account; the current session stays signed in.')]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(required: ['currentPassword', 'newPassword'], properties: [
        new OA\Property(property: 'currentPassword', type: 'string', format: 'password'),
        new OA\Property(property: 'newPassword', type: 'string', format: 'password', minLength: 10, maxLength: 4096),
    ]))]
    #[OA\Response(response: 204, description: 'Password changed.')]
    #[ProblemDoc(401, 'Not signed in (unauthenticated) or wrong current password (invalid_credentials).')]
    #[ProblemDoc(429, 'Too many password checks (too_many_requests).')]
    #[ProblemDoc(422, 'New password too short or too long (violation on newPassword: invalid_password).')]
    public function changePassword(Request $request, #[CurrentUser] SecurityUser $user): Response
    {
        $this->limitPasswordChecks($request, $user);
        $body = RequestBody::fromRequest($request);
        try {
            $this->commands->dispatch(new ChangePassword($user->id(), $body->string('currentPassword'), $body->string('newPassword')));
        } catch (InvalidPassword) {
            // Reported on the field of this request ("password" on registration and reset).
            return Problem::violation('newPassword', 'invalid_password');
        }

        // The stored hash changed, so this session would be signed out on its next request like the others:
        // sign the current device in again with the fresh account (the session id is renewed). Not a sign-in:
        // lastLoginAt is not touched.
        $request->attributes->set(LoginSuccessHandler::SESSION_RENEWAL, true);
        $this->security->login($this->userProvider->refreshUser($user), firewallName: self::FIREWALL);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/me/export', name: 'api_me_export', methods: ['GET'])]
    #[OA\Get(summary: 'Download all the personal data of the account (JSON file)')]
    #[OA\Response(
        response: 200,
        description: 'The export, one entry per bounded context (identity, ...).',
        headers: [new OA\Header(header: 'Content-Disposition', description: 'attachment; filename="classeur-export.json"', schema: new OA\Schema(type: 'string'))],
        content: new OA\JsonContent(type: 'object', example: ['identity' => ['email' => 'jean@exemple.fr']]),
    )]
    #[ProblemDoc(401, 'Not signed in (unauthenticated).')]
    public function export(#[CurrentUser] SecurityUser $user): JsonResponse
    {
        $response = new JsonResponse($this->queries->ask(new ExportPersonalData($user->id())));
        $response->setEncodingOptions(\JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
        $response->headers->set('Content-Disposition', 'attachment; filename="classeur-export.json"');

        return $response;
    }

    #[Route('/api/me/delete', name: 'api_me_delete', methods: ['POST'])]
    #[OA\Post(summary: 'Delete the account and all its data', description: 'Irreversible. The session is ended.')]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(required: ['currentPassword'], properties: [
        new OA\Property(property: 'currentPassword', type: 'string', format: 'password'),
    ]))]
    #[OA\Response(response: 204, description: 'Account deleted.')]
    #[ProblemDoc(401, 'Not signed in (unauthenticated) or wrong password (invalid_credentials).')]
    #[ProblemDoc(429, 'Too many password checks (too_many_requests).')]
    #[ProblemDoc(409, 'The last active administrator cannot delete their account (last_admin).')]
    public function delete(Request $request, #[CurrentUser] SecurityUser $user): Response
    {
        $this->limitPasswordChecks($request, $user);
        $this->commands->dispatch(new DeleteAccount($user->id(), RequestBody::fromRequest($request)->string('currentPassword')));

        $this->security->logout(validateCsrfToken: false);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
