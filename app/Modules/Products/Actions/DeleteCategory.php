<?php

namespace App\Modules\Products\Actions;

use App\Modules\Products\Models\Category;
use Illuminate\Support\Facades\DB;

/**
 * Soft-delete a product category and, in the same transaction, soft-delete its subcategories so none
 * is left dangling under a removed category. The caller guarantees the category has no products; the
 * soft delete keeps everything recoverable (deleted_at) and FK-safe.
 */
final class DeleteCategory
{
    public function execute(Category $category): void
    {
        DB::transaction(function () use ($category): void {
            $category->subcategories()->delete();
            $category->delete();
        });
    }
}
