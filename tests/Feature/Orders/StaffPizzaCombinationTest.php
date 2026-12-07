<?php

namespace Tests\Feature\Orders;

use App\Modules\Identity\Models\User;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Support\OrderSummaryFormatter;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Products\Models\Category;
use App\Modules\Products\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class StaffPizzaCombinationTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_price_an_explicit_pair_at_half_of_each_whole_price_and_keep_recipe_skus(): void
    {
        [$first, $second] = $this->halves();
        $this->actingAs(User::factory()->administrator()->create());
        $draft = $this->draft($first, $second);
        $this->postJson(route('admin.orders.price-preview'), $draft)->assertOk()->assertJsonPath('data.total', 21000);
        $paired = [...$draft, 'pizza_combinations' => [$this->pair($first, $second)]];
        $this->postJson(route('admin.orders.price-preview'), $paired)->assertOk()->assertJsonPath('data.total', 17000);
        $this->post(route('admin.orders.store'), [...$paired, 'quick' => true])->assertSessionHasNoErrors()->assertRedirect();
        $order = Order::query()->sole();
        $this->assertSame(17000, $order->total);
        $this->assertSame($paired['pizza_combinations'], $order->pizza_combinations);
        $item = $order->items()->sole();
        $this->assertSame('combined_pizza', $item->getRawOriginal('pricing_mode'));
        $this->assertSame([$first->id => 1, $second->id => 1], $item->compositions()->orderBy('id')->pluck('quantity', 'product_id')->all());
        $this->assertStringContainsString('Pizza combinada', app(OrderSummaryFormatter::class)->formatAdmin($order));
        $this->assertSame([['name' => 'Pizza combinada: Media muzza + Media especial', 'quantity' => 1]], PrintJob::query()->sole()->payload['lines']);
    }

    public function test_staff_cannot_combine_more_halves_than_are_in_the_order(): void
    {
        [$first, $second] = $this->halves();
        $this->actingAs(User::factory()->administrator()->create());
        $this->postJson(route('admin.orders.price-preview'), [
            ...$this->draft($first, $second), 'pizza_combinations' => [$this->pair($first, $second, 2)],
        ])->assertUnprocessable()->assertJsonValidationErrors('pizza_combinations');
    }

    public function test_public_checkout_cannot_request_an_off_catalog_combination(): void
    {
        $this->postJson(route('public.orders.price-preview'), [
            'items' => [['product_slug' => 'unavailable', 'quantity' => 1]],
            'condition' => 'cooked', 'delivery_type' => 'pickup',
            'pizza_combinations' => [['first_product_id' => 1, 'second_product_id' => 2, 'quantity' => 1]],
        ])->assertUnprocessable()->assertJsonValidationErrors('pizza_combinations');
    }

    /** @return array{Product, Product} */
    private function halves(): array
    {
        $category = Category::create(['name' => 'Pizzas', 'slug' => 'pizzas', 'sort_order' => 1, 'is_active' => true]);
        $product = fn (string $name, int $price, ?Product $whole = null): Product => Product::create([
            'category_id' => $category->id, 'pricing_family' => 'unit', 'name' => $name,
            'slug' => str($name)->slug()->toString(), 'unit_price' => $price, 'half_dozen_price' => $price,
            'dozen_price' => $price, 'sort_order' => 1, 'is_available' => true, 'pizza_whole_product_id' => $whole?->id,
        ]);

        return [$product('Media muzza', 10000, $product('Muzza', 16000)), $product('Media especial', 11000, $product('Especial', 18000))];
    }

    /** @return array<string, mixed> */
    private function draft(Product $first, Product $second): array
    {
        return ['items' => [['product_id' => $first->id, 'quantity' => 1], ['product_id' => $second->id, 'quantity' => 1]],
            'condition' => 'cooked', 'delivery_type' => 'pickup'];
    }

    /** @return array{first_product_id: int, second_product_id: int, quantity: int} */
    private function pair(Product $first, Product $second, int $quantity = 1): array
    {
        return ['first_product_id' => $first->id, 'second_product_id' => $second->id, 'quantity' => $quantity];
    }
}
