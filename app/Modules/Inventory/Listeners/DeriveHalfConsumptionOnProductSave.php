<?php

namespace App\Modules\Inventory\Listeners;

use App\Modules\Inventory\Actions\SyncDerivedProductConsumption;
use App\Modules\Products\Events\ProductSaved;

/**
 * When a product is saved as (or linked to) a half pizza, derive its consumption from the whole it
 * points to, so a half linked to an already-configured whole no longer waits for the whole to be
 * re-saved or the backfill command. Runs the same derivation action as configuring the whole:
 * it never overwrites a manual half and fails loudly (rolling back the save) on a precision misfit.
 */
final readonly class DeriveHalfConsumptionOnProductSave
{
    public function __construct(private SyncDerivedProductConsumption $sync) {}

    public function handle(ProductSaved $event): void
    {
        if ($event->wholeProductId === null) {
            return;
        }

        // Re-derive every half of this whole; it is idempotent for the already-derived siblings.
        $this->sync->forSource($event->wholeProductId, $event->adminId);
    }
}
