<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http;

use App\Identity\Application\Exception\InvalidCredentials;
use App\Identity\Domain\Exception\AccountBlocked;
use App\Identity\Domain\Exception\AccountNotActive;
use App\Identity\Domain\Exception\CannotBlockSelf;
use App\Identity\Domain\Exception\HandleAlreadyUsed;
use App\Identity\Domain\Exception\InvalidCardLanguage;
use App\Identity\Domain\Exception\InvalidDisplayName;
use App\Identity\Domain\Exception\InvalidEmail;
use App\Identity\Domain\Exception\InvalidHandle;
use App\Identity\Domain\Exception\InvalidPassword;
use App\Identity\Domain\Exception\InvalidToken;
use App\Identity\Domain\Exception\LastAdmin;
use App\Identity\Domain\Exception\UserNotFound;
use App\Shared\Presentation\Http\ExceptionProblemMapper;
use App\Shared\Presentation\Http\Problem;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * problem+json translation of the Identity exceptions.
 */
final readonly class IdentityProblemMapper implements ExceptionProblemMapper
{
    public function toProblem(\Throwable $error): ?JsonResponse
    {
        return match (true) {
            $error instanceof InvalidEmail => Problem::violation('email', 'invalid_email'),
            $error instanceof InvalidDisplayName => Problem::violation('displayName', 'invalid_display_name'),
            $error instanceof InvalidPassword => Problem::violation('password', 'invalid_password'),
            $error instanceof InvalidCardLanguage => Problem::violation('cardLanguage', 'invalid_card_language'),
            $error instanceof InvalidHandle => Problem::violation('handle', 'invalid_handle'),
            $error instanceof InvalidToken => Problem::response(400, 'invalid_token', 'The token is invalid or expired.'),
            $error instanceof InvalidCredentials => Problem::response(401, 'invalid_credentials', 'Invalid credentials.'),
            $error instanceof UserNotFound => Problem::response(404, 'not_found', 'Not found.'),
            $error instanceof HandleAlreadyUsed => Problem::response(409, 'handle_taken', 'This handle is already used by another account.'),
            $error instanceof LastAdmin => Problem::response(409, 'last_admin', 'At least one active administrator must remain.'),
            $error instanceof AccountNotActive => Problem::response(409, 'account_not_active', 'Only an active account can become an administrator.'),
            $error instanceof CannotBlockSelf => Problem::response(409, 'cannot_block_self', 'You cannot block your own account.'),
            $error instanceof AccountBlocked => Problem::response(403, 'account_blocked', 'This account is blocked.'),
            default => null,
        };
    }
}
