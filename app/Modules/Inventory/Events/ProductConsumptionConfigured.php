<?php

namespace App\Modules\Inventory\Events;

/** Dispatched inside the configuring transaction when a person configured a product's consumption by hand. */
final readonly class ProductConsumptionConfigured
{
    public function __construct(public int $productId, public int $adminId) {}
}
