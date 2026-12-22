<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

use App\Identity\Domain\Exception\UserNotFound;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\Port\VerificationTokenRepository;
use App\Identity\Domain\UserStatus;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\EventPublisher;
use App\Shared\Application\RateLimitStateStore;
use App\Shared\Application\TransactionalSession;
use App\Shared\Domain\Clock;

/**
 * An unconfirmed account is removed like a deleted one: with its tokens, and UserDeleted is published so that the
 * other contexts forget it too (it can hold nothing there, but the subscribers are idempotent).
 *
 * The expired rate-limiter states go too: they hold e-mail and IP addresses in clear.
 */
final readonly class PurgeStaleAccountsHandler implements CommandHandler
{
    private const TOKEN_GRACE = '-24 hours';
    private const UNCONFIRMED_ACCOUNT_LIFETIME = '-7 days';

    public function __construct(
        private UserRepository $users,
        private VerificationTokenRepository $tokens,
        private EventPublisher $events,
        private Clock $clock,
        private TransactionalSession $transaction,
        private RateLimitStateStore $rateLimitStates,
    ) {
    }

    public function __invoke(PurgeStaleAccounts $command): PurgeReport
    {
        $now = $this->clock->now();
        $expiredTokens = $this->tokens->removeExpiredBefore($now->modify(self::TOKEN_GRACE));

        $accounts = 0;
        foreach ($this->users->findPendingCreatedBefore($now->modify(self::UNCONFIRMED_ACCOUNT_LIFETIME)) as $candidate) {
            $events = $this->transaction->transactional(function () use ($candidate, $now): array {
                // Read again inside the transaction: the address may have been confirmed (or the account deleted)
                // in the meantime.
                try {
                    $user = $this->users->getFresh($candidate->id());
                } catch (UserNotFound) {
                    return [];
                }
                if (UserStatus::Pending !== $user->status()) {
                    return [];
                }

                $this->tokens->removeForUser($user->id());
                $this->users->remove($user);
                $user->markDeleted($now);

                return $user->pullEvents();
            });

            if ([] !== $events) {
                ++$accounts;
                $this->events->publish(...$events);
            }
        }

        $this->rateLimitStates->pruneExpired();

        return new PurgeReport($expiredTokens, $accounts);
    }
}
