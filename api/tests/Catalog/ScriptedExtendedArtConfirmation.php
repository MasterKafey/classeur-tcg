<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Infrastructure\Game\YuGiOh\ExtendedArtConfirmation;

/**
 * Answers from a script ("<set>|<English name>" => confirmed, unknown = not confirmed), or always fails; records
 * every question.
 */
final class ScriptedExtendedArtConfirmation implements ExtendedArtConfirmation
{
    /** @var list<string> "<set>|<English name>" of each question, in order */
    public array $asked = [];

    /** @param array<string, bool> $answers */
    public function __construct(
        private readonly array $answers = [],
        private readonly ?\RuntimeException $failure = null,
    ) {
    }

    public function confirmsExtendedArt(string $setCode, string $englishName): bool
    {
        $this->asked[] = $setCode.'|'.$englishName;
        if (null !== $this->failure) {
            throw $this->failure;
        }

        return $this->answers[$setCode.'|'.$englishName] ?? false;
    }
}
