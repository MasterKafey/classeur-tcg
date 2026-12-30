<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\GameCode;

/**
 * One game: its rules, its rarities and where its data comes from.
 */
interface GameModule
{
    public function code(): GameCode;

    public function name(): string;

    public function rules(): GameRules;

    public function source(): CatalogSource;

    /** Where the images of each printing come from; null when the game has none (the card image is enough). */
    public function printingImages(): ?PrintingImageSource;

    /** Where the codes of the sets in other regions come from; null when the game has none. */
    public function regionalCodes(): ?RegionalCodeSource;
}
