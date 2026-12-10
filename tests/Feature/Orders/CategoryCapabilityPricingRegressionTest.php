<?php

namespace Tests\Feature\Orders;

use App\Modules\Orders\Enums\OrderCondition;
use App\Modules\Orders\Pricing\OrderPricingEngine;
use App\Modules\Products\Models\Category;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Pricing\EmpanadaUnitPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Category capabilities (price_type, toggles, enabled tags) are a catalogue concern only. Pricing
 * reads the product's own pricing_family and prices, never the category's price_type, so existing
 * empanada/unit products quote exactly as before even when their category's price_type does not
 * match their family (the mixed-category case the backfill reports).
 */
final class CategoryCapabilityPricingRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_empanada_product_prices_as_empanada_even_in_a_simple_price_type_category(): void
    {
        // A legacy/mixed category whose price_type backfilled to simple, still holding an empanada product.
        $category = Category::query()->create([
            'name' => 'Mixta', 'slug' => 'mixta', 'sort_order' => 1, 'is_active' => true, 'price_type' => 'simple',
        ]);
        $dulce = $this->empanada($category, 'Dulce', 20000);

        $quote = $this->engine()->quote([['product_id' => $dulce->id, 'quantity' => 12]], OrderCondition::Cooked);

        // 12 at the dozen price, unchanged by the category's price_type.
        $this->assertSame(20000, $quote->total);
        $this->assertSame(1800, $dulce->unit_price);
    }

    public function test_a_unit_product_prices_per_unit_even_in_an_empanada_price_type_category(): void
    {
        $category = Category::query()->create([
            'name' => 'Bebidas', 'slug' => 'bebidas', 'sort_order' => 2, 'is_active' => true, 'price_type' => 'empanada',
        ]);
        $water = Product::query()->create([
            'category_id' => $category->id,
            'pricing_family' => 'unit',
            'name' => 'Agua',
            'slug' => 'agua',
            'unit_price' => 1500,
            'half_dozen_price' => 0,
            'dozen_price' => 0,
            'is_available' => true,
            'sort_order' => 1,
        ]);

        $quote = $this->engine()->quote([['product_id' => $water->id, 'quantity' => 3]], OrderCondition::Cooked);

        // 3 × 1500, no dozen grouping, no raw discount: identical to the pre-capabilities behaviour.
        $this->assertSame(4500, $quote->total);
    }

    private function engine(): OrderPricingEngine
    {
        return app(OrderPricingEngine::class);
    }

    private function empanada(Category $category, string $name, int $dozenPrice): Product
    {
        return Product::query()->create([
            'category_id' => $category->id,
            'pricing_family' => 'empanada',
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
            'unit_price' => EmpanadaUnitPrice::fromDozen($dozenPrice, 10),
            'half_dozen_price' => 0,
            'dozen_price' => $dozenPrice,
            'is_available' => true,
            'sort_order' => 1,
        ]);
    }
}
