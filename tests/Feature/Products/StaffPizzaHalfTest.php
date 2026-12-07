<?php

namespace Tests\Feature\Products;

use App\Modules\Identity\Models\User;
use App\Modules\Orders\Models\Order;
use App\Modules\Products\Models\Category;
use App\Modules\Products\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class StaffPizzaHalfTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_link_a_half_pizza_and_sell_it_at_its_own_fixed_price(): void
    {
        [$whole, $half] = $this->createHalfVariant();
        $this->assertSame($whole->id, $half->pizza_whole_product_id);
        $this->assertSame(18000, $whole->unit_price);
        $this->assertSame(10000, $half->unit_price);

        $draft = [
            'items' => [['product_id' => $half->id, 'quantity' => 1]],
            'condition' => 'cooked', 'delivery_type' => 'pickup',
        ];
        $this->postJson(route('admin.orders.price-preview'), $draft)
            ->assertOk()->assertJsonPath('data.total', 10000);
        $this->post(route('admin.orders.store'), [...$draft, 'quick' => true])
            ->assertSessionHasNoErrors()->assertRedirect();
        $order = Order::query()->sole();
        $this->assertSame(10000, $order->total);
        $line = $order->items()->sole();
        $this->assertSame($half->id, $line->product_id);
        $this->assertSame(1, $line->units_count);
    }

    public function test_storefront_lists_the_whole_pizza_but_cannot_view_or_quote_the_private_half(): void
    {
        [$whole, $half] = $this->createHalfVariant();
        $this->app['auth']->forgetGuards();
        $this->getJson(route('public.products.index'))
            ->assertOk()->assertJsonPath('data.0.slug', $whole->slug)->assertJsonCount(1, 'data');
        $this->get(route('public.products.show', ['slug' => $half->slug]))->assertNotFound();
        $quote = fn (Product $product): array => [
            'items' => [['product_slug' => $product->slug, 'quantity' => 1]],
            'condition' => 'cooked', 'delivery_type' => 'pickup',
        ];
        $this->postJson(route('public.orders.price-preview'), $quote($half))
            ->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->postJson(route('public.orders.price-preview'), $quote($whole))
            ->assertOk()->assertJsonPath('data.total', 18000);
    }

    public function test_a_linked_half_cannot_reference_another_half(): void
    {
        [, $half] = $this->createHalfVariant();
        $this->post(route('admin.products.store'), [
            ...$this->payload($half->category_id, 'Invalid nested half', 8000),
            'pizza_whole_product_id' => $half->id,
        ])->assertSessionHasErrors('pizza_whole_product_id');
        $this->assertDatabaseCount('products', 2);
    }

    /** @return array{Product, Product} */
    private function createHalfVariant(): array
    {
        $this->actingAs(User::factory()->administrator()->create());
        $category = Category::query()->create(['name' => 'Pizzas', 'slug' => 'pizzas', 'sort_order' => 1, 'is_active' => true]);
        $this->post(route('admin.products.store'), $this->payload($category->id, 'Especial', 18000))
            ->assertSessionHasNoErrors()->assertRedirect();
        $whole = Product::query()->sole();
        $this->post(route('admin.products.store'), [
            ...$this->payload($category->id, 'Media especial', 10000),
            'pizza_whole_product_id' => $whole->id,
        ])->assertSessionHasNoErrors()->assertRedirect();

        return [$whole, Product::query()->where('slug', 'media-especial')->sole()];
    }

    /** @return array<string, int|string|bool> */
    private function payload(int $category, string $name, int $price): array
    {
        return ['name' => $name, 'category_id' => $category, 'pricing_family' => 'unit',
            'unit_price' => $price, 'is_available' => true, 'sort_order' => 1];
    }
}
