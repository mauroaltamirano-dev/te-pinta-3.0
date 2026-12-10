<?php

namespace App\Modules\Products\Support;

use App\Modules\Products\Enums\CategoryPriceType;
use App\Modules\Products\Enums\ProductPricingFamily;
use Illuminate\Support\Facades\DB;

/**
 * Derives each category's capability columns from the products it already owns, so an upgrade
 * preserves exactly what is visible today:
 *  - price_type = the dominant product pricing family (unit -> simple), or simple when empty;
 *  - ingredients_enabled / description_enabled = true only where a product already uses the field.
 *
 * A category whose products mix pricing families keeps every product's own family untouched; it
 * is set to its dominant family and reported for later manual resolution. The migration calls
 * run() once; it is also callable directly so the derivation is testable.
 */
final class CategoryCapabilityBackfill
{
    /**
     * @return list<array{id: int, name: string}> categories with mixed product families
     */
    public function run(): array
    {
        $mixed = [];

        $categories = DB::table('categories')->whereNull('deleted_at')->get(['id', 'name']);

        foreach ($categories as $category) {
            $families = DB::table('products')
                ->where('category_id', $category->id)
                ->whereNull('deleted_at')
                ->selectRaw('pricing_family, count(*) as total')
                ->groupBy('pricing_family')
                ->orderByDesc('total')
                ->orderBy('pricing_family')
                ->get();

            $priceType = $families->isEmpty()
                ? CategoryPriceType::Simple
                : CategoryPriceType::fromPricingFamily(ProductPricingFamily::from((string) $families->first()->pricing_family));

            if ($families->count() > 1) {
                $mixed[] = ['id' => (int) $category->id, 'name' => (string) $category->name];
            }

            $usesIngredients = DB::table('products')
                ->where('category_id', $category->id)
                ->whereNull('deleted_at')
                ->whereNotNull('public_ingredients')
                ->exists();

            $usesDescription = DB::table('products')
                ->where('category_id', $category->id)
                ->whereNull('deleted_at')
                ->whereNotNull('description')
                ->exists();

            DB::table('categories')->where('id', $category->id)->update([
                'price_type' => $priceType->value,
                'ingredients_enabled' => $usesIngredients,
                'description_enabled' => $usesDescription,
            ]);
        }

        return $mixed;
    }
}
