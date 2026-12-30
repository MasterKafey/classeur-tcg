<?php

declare(strict_types=1);

namespace App\Catalog\Domain\QuickEntry;

/** Why a piece of quick-entry text gives no line. */
enum RejectionReason: string
{
    case UnknownNumber = 'unknown_number';
    case UnknownRarity = 'unknown_rarity';
    case RarityNotInCard = 'rarity_not_in_card';
    case UnknownFinish = 'unknown_finish';
    case FinishNotInCard = 'finish_not_in_card';
    case InvalidQuantity = 'invalid_quantity';
    /** A number printed with a regional code whose counterpart in the set is not verified: refused, never guessed. */
    case RegionalNumberUnverified = 'regional_number_unverified';
}
