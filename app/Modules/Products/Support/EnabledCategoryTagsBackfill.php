<?php

namespace App\Modules\Products\Support;

use Illuminate\Support\Facades\DB;

/**
 * Seeds category_tag from the tags existing products already use, so enabling per-category tag
 * scoping never strips a tag an existing product already carries. Callable directly for testing;
 * the migration calls run() once. Idempotent: it skips pairs already enabled.
 */
final class EnabledCategoryTagsBackfill
{
    public function run(): void
    {
        $pairs = DB::table('products')
            ->join('product_tag', 'product_tag.product_id', '=', 'products.id')
            ->whereNull('products.deleted_at')
            ->distinct()
            ->get(['products.category_id', 'product_tag.tag_id']);

        foreach ($pairs as $pair) {
            DB::table('category_tag')->insertOrIgnore([
                'category_id' => $pair->category_id,
                'tag_id' => $pair->tag_id,
            ]);
        }
    }
}
