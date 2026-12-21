<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

use App\Catalog\Domain\Exception\CorrectionAlreadyDecided;
use App\Catalog\Domain\Exception\InvalidCorrectionName;
use App\Catalog\Domain\Exception\InvalidLocalizedNames;

/**
 * A name proposed by a user for a card in one language, waiting for an administrator's decision. Users and
 * administrators are opaque UUID strings: Catalog does not know Identity.
 */
final class NameCorrection
{
    private const MAX_LENGTH = 100;

    private CorrectionStatus $status = CorrectionStatus::Pending;
    private ?string $decidedBy = null;
    private ?\DateTimeImmutable $decidedAt = null;
    private ?string $acceptedName = null;
    /**
     * Optimistic lock, kept by the persistence: saving a copy read before another decision was saved fails, so that
     * two concurrent decisions cannot both win.
     */
    private int $version = 1; // @phpstan-ignore property.onlyWritten (read by Doctrine only)

    private function __construct(
        private readonly NameCorrectionId $id,
        private readonly CardId $cardId,
        private readonly SetId $setId,
        private readonly string $language,
        private readonly string $proposedName,
        private ?string $proposedBy,
        private readonly \DateTimeImmutable $proposedAt,
    ) {
    }

    /**
     * @throws InvalidCorrectionName for a blank, too long or control-character name
     * @throws InvalidLocalizedNames for an unsupported language
     */
    public static function propose(
        NameCorrectionId $id,
        CardId $cardId,
        SetId $setId,
        string $language,
        string $name,
        string $proposedBy,
        \DateTimeImmutable $at,
    ): self {
        if (!LocalizedNames::supports($language)) {
            throw new InvalidLocalizedNames();
        }

        return new self($id, $cardId, $setId, $language, self::cleanName($name), $proposedBy, $at);
    }

    /**
     * @throws CorrectionAlreadyDecided
     * @throws InvalidCorrectionName
     */
    public function accept(string $adminId, string $name, \DateTimeImmutable $at): void
    {
        $this->assertPending();
        $name = self::cleanName($name);

        $this->status = CorrectionStatus::Accepted;
        $this->acceptedName = $name;
        $this->decide($adminId, $at);
    }

    /**
     * @throws CorrectionAlreadyDecided
     */
    public function reject(string $adminId, \DateTimeImmutable $at): void
    {
        $this->assertPending();

        $this->status = CorrectionStatus::Rejected;
        $this->decide($adminId, $at);
    }

    /**
     * Keeps the decision without the administrator who took it (the account is gone).
     */
    public function forgetDecider(): void
    {
        $this->decidedBy = null;
    }

    public function id(): NameCorrectionId
    {
        return $this->id;
    }

    public function cardId(): CardId
    {
        return $this->cardId;
    }

    public function setId(): SetId
    {
        return $this->setId;
    }

    public function language(): string
    {
        return $this->language;
    }

    public function proposedName(): string
    {
        return $this->proposedName;
    }

    public function proposedBy(): ?string
    {
        return $this->proposedBy;
    }

    public function proposedAt(): \DateTimeImmutable
    {
        return $this->proposedAt;
    }

    public function status(): CorrectionStatus
    {
        return $this->status;
    }

    public function decidedBy(): ?string
    {
        return $this->decidedBy;
    }

    public function decidedAt(): ?\DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function acceptedName(): ?string
    {
        return $this->acceptedName;
    }

    private function decide(string $adminId, \DateTimeImmutable $at): void
    {
        $this->decidedBy = $adminId;
        $this->decidedAt = $at;
    }

    private function assertPending(): void
    {
        if (CorrectionStatus::Pending !== $this->status) {
            throw new CorrectionAlreadyDecided();
        }
    }

    /**
     * The name trimmed, or an error when it is empty, too long or holds a control character.
     *
     * @throws InvalidCorrectionName
     */
    public static function cleanName(string $name): string
    {
        $name = trim($name);
        if ('' === $name || mb_strlen($name) > self::MAX_LENGTH || 1 === preg_match('/\p{Cc}/u', $name)) {
            throw new InvalidCorrectionName();
        }

        return $name;
    }
}
