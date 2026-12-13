<?php

namespace App\Modules\Products\Http\Controllers;

use App\Modules\Inventory\Queries\ProductInventoryOverview;
use App\Modules\Products\Models\Product;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Product-centric single page. It composes Inventory read-models through the
 * ProductInventoryOverview seam; Products never touches Inventory tables or models directly.
 * Read-only: no writes, no schema. Edits link out to the existing Inventory flows.
 */
final class ProductDetailController
{
    public function show(Product $product, ProductInventoryOverview $overview): Response
    {
        Gate::authorize('viewAny', Product::class);

        return Inertia::render('admin/products/show', [
            'product' => ['id' => $product->id, 'name' => $product->name],
            'can_view_accounting' => Gate::allows('finance.view'),
            ...$overview->execute($product->id),
        ]);
    }
}
