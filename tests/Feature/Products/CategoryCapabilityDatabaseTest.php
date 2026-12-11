<?php

namespace Tests\Feature\Products;

use App\Modules\Products\Enums\CategoryPriceType;
use App\Modules\Products\Models\Category;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Support\CategoryCapabilityBackfill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CategoryCapabilityDatabaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_category_defaults_to_simple_price_type_and_capability_toggles(): void
    {
        $category = Category::query()->create(['name' => 'Bebidas', 'slug' => 'bebidas', 'sort_order' => 1, 'is_active' => true]);

        $category->refresh();
        $this->assertSame(CategoryPriceType::Simple, $category->price_type);
        $this->assertFalse($category->ingredients_enabled);
        $this->assertTrue($category->description_enabled);
    }

    public function test_a_category_persists_its_capability_columns(): void
    {
        $category = Category::query()->create([
            'name' => 'Pizzas',
            'slug' => 'pizzas',
            'sort_order' => 1,
            'is_active' => true,
            'price_type' => CategoryPriceType::Pizza,
            'ingredients_enabled' => true,
            'description_enabled' => false,
        ]);

        $category->refresh();
        $this->assertSame(CategoryPriceType::Pizza, $category->price_type);
        $this->assertTrue($category->ingredients_enabled);
        $this->assertFalse($category->description_enabled);
        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'price_type' => 'pizza',
            'ingredients_enabled' => true,
            'description_enabled' => false,
        ]);
    }

    public function test_backfill_derives_price_type_from_the_dominant_product_family(): void
    {
        $empanadas = $this->category('Empanadas');
        $this->product($empanadas, 'Carne', 'empanada');
        $this->product($empanadas, 'Pollo', 'empanada');

        $bebidas = $this->category('Bebidas');
        $this->product($bebidas, 'Agua', 'unit');

        $vacia = $this->category('Vacía');

        $report = (new CategoryCapabilityBackfill)->run();

        $this->assertSame(CategoryPriceType::Empanada, $empanadas->refresh()->price_type);
        $this->assertSame(CategoryPriceType::Simple, $bebidas->refresh()->price_type);
        $this->assertSame(CategoryPriceType::Simple, $vacia->refresh()->price_type);
        $this->assertSame([], $report);
    }

    public function test_backfill_reports_mixed_family_categories_without_changing_product_families(): void
    {
        $mixta = $this->category('Mixta');
        $empA = $this->product($mixta, 'Carne', 'empanada');
        $empB = $this->product($mixta, 'Pollo', 'empanada');
        $drink = $this->product($mixta, 'Agua', 'unit');

        $report = (new CategoryCapabilityBackfill)->run();

        // Dominant family (2 empanada vs 1 unit) wins, but the category is flagged for review.
        $this->assertSame(CategoryPriceType::Empanada, $mixta->refresh()->price_type);
        $this->assertSame([['id' => $mixta->id, 'name' => 'Mixta']], $report);

        // No product changes its own pricing family.
        $this->assertSame('empanada', $empA->refresh()->pricing_family->value);
        $this->assertSame('empanada', $empB->refresh()->pricing_family->value);
        $this->assertSame('unit', $drink->refresh()->pricing_family->value);
    }

    public function test_backfill_enables_toggles_only_where_products_already_use_the_field(): void
    {
        $withIngredients = $this->category('Con ingredientes');
        $this->product($withIngredients, 'Carne', 'empanada', publicIngredients: 'Carne, cebolla');

        $withoutExtras = $this->category('Sin extras');
        $this->product($withoutExtras, 'Agua', 'unit', description: null);

        (new CategoryCapabilityBackfill)->run();

        $this->assertTrue($withIngredients->refresh()->ingredients_enabled);
        $this->assertFalse($withoutExtras->refresh()->ingredients_enabled);
    }

    private function category(string $name): Category
    {
        return Category::query()->create([
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
            'sort_order' => 1,
            'is_active' => true,
        ]);
    }

    private function product(Category $category, string $name, string $family, ?string $description = 'desc', ?string $publicIngredients = null): Product
    {
        return Product::query()->create([
            'category_id' => $category->id,
            'pricing_family' => $family,
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
            'description' => $description,
            'public_ingredients' => $publicIngredients,
            'unit_price' => 2_000,
            'half_dozen_price' => 12_000,
            'dozen_price' => 20_000,
            'is_available' => true,
            'sort_order' => 1,
        ]);
    }
}
