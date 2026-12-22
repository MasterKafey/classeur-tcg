<?php

declare(strict_types=1);

namespace App\Tests\Catalog\InMemory;

use App\Catalog\Domain\CardId;
use App\Catalog\Domain\CorrectionStatus;
use App\Catalog\Domain\NameCorrection;
use App\Catalog\Domain\NameCorrectionId;
use App\Catalog\Domain\Port\NameCorrectionRepository;

final class InMemoryNameCorrectionRepository implements NameCorrectionRepository
{
    /** @var array<string, NameCorrection> */
    private array $corrections = [];

    #[\Override]
    public function save(NameCorrection $correction): void
    {
        $this->corrections[$correction->id()->toString()] = $correction;
    }

    #[\Override]
    public function find(NameCorrectionId $id): ?NameCorrection
    {
        return $this->corrections[$id->toString()] ?? null;
    }

    #[\Override]
    public function hasPending(string $userId, CardId $cardId, string $language): bool
    {
        foreach ($this->corrections as $correction) {
            if (
                CorrectionStatus::Pending === $correction->status()
                && $correction->proposedBy() === $userId
                && $correction->cardId()->equals($cardId)
                && $correction->language() === $language
            ) {
                return true;
            }
        }

        return false;
    }

    #[\Override]
    public function page(?CorrectionStatus $status, int $page, int $perPage): array
    {
        $perPage = max(1, $perPage);
        $matching = $this->newestFirst(array_filter(
            $this->corrections,
            static fn (NameCorrection $correction): bool => null === $status || $correction->status() === $status,
        ));

        return [
            'items' => \array_slice($matching, (max(1, $page) - 1) * $perPage, $perPage),
            'total' => \count($matching),
        ];
    }

    #[\Override]
    public function ofUser(string $userId): array
    {
        return $this->newestFirst(array_filter(
            $this->corrections,
            static fn (NameCorrection $correction): bool => $correction->proposedBy() === $userId,
        ));
    }

    #[\Override]
    public function removeOfUser(string $userId): void
    {
        $this->corrections = array_filter(
            $this->corrections,
            static fn (NameCorrection $correction): bool => $correction->proposedBy() !== $userId,
        );
    }

    #[\Override]
    public function forgetDecider(string $adminId): void
    {
        foreach ($this->corrections as $correction) {
            if ($correction->decidedBy() === $adminId) {
                $correction->forgetDecider();
            }
        }
    }

    /**
     * @param array<string, NameCorrection> $corrections
     *
     * @return list<NameCorrection>
     */
    private function newestFirst(array $corrections): array
    {
        $list = array_values($corrections);
        usort($list, static fn (NameCorrection $a, NameCorrection $b): int => $b->proposedAt() <=> $a->proposedAt() ?: $b->id()->toString() <=> $a->id()->toString());

        return $list;
    }
}
