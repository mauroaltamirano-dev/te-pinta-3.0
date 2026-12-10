<?php

namespace App\Modules\Inventory\Listeners;

use App\Modules\Inventory\Actions\SyncDerivedProductConsumption;
use App\Modules\Inventory\Events\ProductConsumptionConfigured;

final readonly class SyncDerivedConsumptionOnConfigure
{
    public function __construct(private SyncDerivedProductConsumption $sync) {}

    public function handle(ProductConsumptionConfigured $event): void
    {
        $this->sync->forSource($event->productId, $event->adminId);
    }
}
