<?php

namespace App\Modules\Products\Events;

/**
 * Dispatched inside the product write transaction after a product is created or updated.
 * Carries only Products-owned facts; listeners in other modules react to a saved product
 * (for example deriving a half pizza's consumption from the whole it points to).
 */
final readonly class ProductSaved
{
    public function __construct(
        public int $productId,
        public ?int $wholeProductId,
        public int $adminId,
    ) {}
}
