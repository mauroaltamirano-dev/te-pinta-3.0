<?php

namespace Tests\Feature\Products;

use App\Modules\Identity\Models\User;
use App\Modules\Products\Models\Category;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\Tag;
use App\Modules\Products\Support\EnabledCategoryTagsBackfill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CategoryTagScopingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_product_can_be_assigned_a_tag_its_category_enables(): void
    {
        $admin = User::factory()->administrator()->create();
        $category = $this->category('Empanadas');
        $vegetarian = Tag::query()->create(['name' => 'Vegetariana', 'slug' => 'vegetariana']);
        $category->enabledTags()->attach($vegetarian->id);

        $this->actingAs($admin)
            ->post(route('admin.products.store'), $this->payload($category, ['tags' => [$vegetarian->id]]))
            ->assertRedirect(route('admin.products.index'));

        $product = Product::query()->sole();
        $this->assertTrue($product->tags()->whereKey($vegetarian->id)->exists());
    }

    public function test_a_product_cannot_be_assigned_a_tag_its_category_does_not_enable(): void
    {
        $admin = User::factory()->administrator()->create();
        $category = $this->category('Empanadas');
        $spicy = Tag::query()->create(['name' => 'Picante', 'slug' => 'picante']);
        // Not enabled on the category.

        $this->actingAs($admin)
            ->from(route('admin.products.index'))
            ->post(route('admin.products.store'), $this->payload($category, ['tags' => [$spicy->id]]))
            ->assertSessionHasErrors(['tags.0']);

        $this->assertSame(0, Product::query()->count());
    }

    public function test_backfill_enables_the_tags_existing_products_already_use(): void
    {
        $empanadas = $this->category('Empanadas');
        $bebidas = $this->category('Bebidas');
        $vegetarian = Tag::query()->create(['name' => 'Vegetariana', 'slug' => 'vegetariana']);
        $spicy = Tag::query()->create(['name' => 'Picante', 'slug' => 'picante']);

        $carne = $this->product($empanadas, 'Carne');
        $carne->tags()->attach([$vegetarian->id, $spicy->id]);
        $agua = $this->product($bebidas, 'Agua');

        (new EnabledCategoryTagsBackfill)->run();

        $this->assertEqualsCanonicalizing(
            [$vegetarian->id, $spicy->id],
            $empanadas->refresh()->enabledTags()->pluck('tags.id')->all(),
        );
        $this->assertSame([], $bebidas->refresh()->enabledTags()->pluck('tags.id')->all());
    }

    private function category(string $name): Category
    {
        return Category::query()->create(['name' => $name, 'slug' => str($name)->slug()->toString(), 'sort_order' => 1, 'is_active' => true]);
    }

    private function product(Category $category, string $name): Product
    {
        return Product::query()->create([
            'category_id' => $category->id,
            'pricing_family' => 'empanada',
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
            'unit_price' => 2_000,
            'half_dozen_price' => 12_000,
            'dozen_price' => 20_000,
            'is_available' => true,
            'sort_order' => 1,
        ]);
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    private function payload(Category $category, array $overrides = []): array
    {
        return array_merge([
            'name' => 'Criolla',
            'description' => null,
            'category_id' => $category->id,
            'tags' => [],
            'pricing_family' => 'empanada',
            'dozen_price' => 16_000,
            'is_available' => true,
            'sort_order' => 1,
        ], $overrides);
    }
}
