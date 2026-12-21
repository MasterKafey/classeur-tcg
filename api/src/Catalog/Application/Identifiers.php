<?php

declare(strict_types=1);

namespace App\Catalog\Application;

use App\Catalog\Application\Exception\CorrectionNotFound;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Exception\CardNotFound;
use App\Catalog\Domain\Exception\GameNotFound;
use App\Catalog\Domain\Exception\InvalidGameCode;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\NameCorrectionId;
use App\Catalog\Domain\SetId;

/**
 * Identifiers received from outside: a malformed one names nothing, so it is "not found", never a crash.
 */
final class Identifiers
{
    /**
     * @throws SetNotFound
     */
    public static function setId(string $value): SetId
    {
        try {
            return SetId::fromString($value);
        } catch (\InvalidArgumentException $e) {
            throw new SetNotFound(previous: $e);
        }
    }

    /**
     * @throws CardNotFound
     */
    public static function cardId(string $value): CardId
    {
        try {
            return CardId::fromString($value);
        } catch (\InvalidArgumentException $e) {
            throw new CardNotFound(previous: $e);
        }
    }

    /**
     * @throws CorrectionNotFound
     */
    public static function correctionId(string $value): NameCorrectionId
    {
        try {
            return NameCorrectionId::fromString($value);
        } catch (\InvalidArgumentException $e) {
            throw new CorrectionNotFound(previous: $e);
        }
    }

    /**
     * @throws GameNotFound
     */
    public static function gameCode(string $value): GameCode
    {
        try {
            return GameCode::fromString($value);
        } catch (InvalidGameCode $e) {
            throw new GameNotFound(previous: $e);
        }
    }
}
