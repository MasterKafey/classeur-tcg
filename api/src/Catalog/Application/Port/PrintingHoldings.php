<?php

declare(strict_types=1);

namespace App\Catalog\Application\Port;

/**
 * What the collections hold of a printing, as the catalogue needs it when two stored printings turn out to be the
 * same physical card (a duplicate card row left by an older synchronisation): implemented by Collection.
 */
interface PrintingHoldings
{
    /**
     * Moves onto $toPrintingId (of card $toCardId) every copy held and every movement recorded of $fromPrintingId:
     * the quantities of a user in a language add up. Nothing is held of $fromPrintingId afterwards.
     *
     * @throws \Throwable when the copies cannot all be moved (a quantity beyond the limit...): the caller's
     *                    transaction is to be rolled back, nothing moved
     */
    public function transfer(string $fromPrintingId, string $toPrintingId, string $toCardId): void;
}
