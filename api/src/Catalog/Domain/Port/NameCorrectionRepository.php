<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\CardId;
use App\Catalog\Domain\CorrectionStatus;
use App\Catalog\Domain\Exception\CorrectionAlreadyDecided;
use App\Catalog\Domain\NameCorrection;
use App\Catalog\Domain\NameCorrectionId;

/**
 * Users and administrators are opaque UUID strings: Catalog does not know Identity.
 */
interface NameCorrectionRepository
{
    /**
     * @throws CorrectionAlreadyDecided when another decision was saved since this copy was read
     */
    public function save(NameCorrection $correction): void;

    public function find(NameCorrectionId $id): ?NameCorrection;

    /**
     * Whether the user already has a pending proposal for this card and language.
     */
    public function hasPending(string $userId, CardId $cardId, string $language): bool;

    /**
     * @param int $page 1-based
     *
     * @return array{items: list<NameCorrection>, total: int} most recently proposed first
     */
    public function page(?CorrectionStatus $status, int $page, int $perPage): array;

    /**
     * @return list<NameCorrection> most recently proposed first
     */
    public function ofUser(string $userId): array;

    public function removeOfUser(string $userId): void;

    /**
     * Keeps the decisions an administrator took, without the administrator.
     */
    public function forgetDecider(string $adminId): void;
}
