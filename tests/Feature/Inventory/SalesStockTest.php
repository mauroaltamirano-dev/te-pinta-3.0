<?php

namespace Tests\Feature\Inventory;

use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\ConfigureProductInventoryConsumption;
use App\Modules\Inventory\Actions\RecordInventoryTransaction;
use App\Modules\Inventory\Data\InventoryMovementData;
use App\Modules\Inventory\Data\InventoryTransactionData;
use App\Modules\Inventory\Enums\InventorySourceType;
use App\Modules\Inventory\Enums\InventoryTransactionType;
use App\Modules\Inventory\Models\InventoryCategory;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\InventoryUnit;
use App\Modules\Orders\Actions\CreateOrder;
use App\Modules\Orders\Actions\UpdateOrderStatus;
use App\Modules\Orders\Data\OrderCheckoutData;
use App\Modules\Orders\Enums\DeliveryType;
use App\Modules\Orders\Enums\OrderCondition;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\PaymentStatus;
use App\Modules\Products\Models\Category;
use App\Modules\Products\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SalesStockTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/admin/inventory/sales-stock';

    public function test_staff_gets_real_finished_units_and_bottles_and_delivery_moves_the_count(): void
    {
        $owner = User::factory()->administrator()->create();
        $food = $this->product('Dulce');
        $drink = $this->product('Cerveza');
        $foodItem = $this->item('Empanada terminada', 'unit', 'count');
        $drinkItem = $this->item('Botella', 'unit', 'count');
        $this->receive($owner, $foodItem, '32');
        $this->receive($owner, $drinkItem, '6');
        $this->configure($owner, $food, [$this->stockComponent($foodItem, '1')]);
        $this->configure($owner, $drink, [$this->stockComponent($drinkItem, '1')]);

        $this->actingAs(User::factory()->withRole(Role::Waiter)->create())
            ->getJson(self::PATH)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['data' => [
                ['product_id' => $food->id, 'kind' => 'counted', 'units' => '32'],
                ['product_id' => $drink->id, 'kind' => 'counted', 'units' => '6'],
            ]]);

        $order = app(CreateOrder::class)->execute(new OrderCheckoutData(items: [['product_id' => $food->id, 'quantity' => 1]], addons: [], condition: OrderCondition::Cooked, deliveryType: DeliveryType::DineIn, deliveryPeriod: null, deliveryDate: null, deliveryTime: null, deliveryAddress: null, notes: null, customerId: null, customerName: null, customerPhone: null, customerPhoneNormalized: null, customerAddress: null, paymentStatus: PaymentStatus::Unpaid), OrderSource::Pos, $owner->id);
        $this->getJson(self::PATH)->assertJsonPath('data.0.units', '32');
        app(UpdateOrderStatus::class)->execute($order, OrderStatus::Delivered, $owner->id);
        $this->getJson(self::PATH)->assertOk()->assertJsonPath('data.0.units', '31')
            ->assertJsonPath('data.1.units', '6');
        $this->assertDatabaseCount('inventory_stock_movements', 3);
    }

    public function test_shared_ingredients_yield_an_exact_upper_bound_and_unknown_does_not_mean_zero(): void
    {
        $owner = User::factory()->administrator()->create();
        $pizza = $this->product('Muzzarella');
        $unknown = $this->product('Sin fórmula');
        $untracked = $this->product('Sin stock');
        $empty = $this->product('Agotado');
        $prepizza = $this->item('Prepizza', 'unit', 'count');
        $cheese = $this->item('Muzzarella', 'g', 'weight');
        $noStock = $this->item('Botella agotada', 'unit', 'count');
        $this->receive($owner, $prepizza, '5');
        $this->receive($owner, $cheese, '699.999999');
        $this->configure($owner, $pizza, [$this->stockComponent($prepizza, '1'), $this->stockComponent($cheese, '350')]);
        app(ConfigureProductInventoryConsumption::class)->execute($untracked->id, 'no_inventory', [], $owner->id);
        $this->configure($owner, $empty, [$this->stockComponent($noStock, '1')]);
        $this->product('No publicado', available: false);

        $this->actingAs($owner)->getJson(self::PATH)->assertOk()->assertExactJson(['data' => [
            ['product_id' => $pizza->id, 'kind' => 'capacity', 'units' => '1'],
            ['product_id' => $unknown->id, 'kind' => 'unknown', 'units' => null],
            ['product_id' => $untracked->id, 'kind' => 'untracked', 'units' => null],
            ['product_id' => $empty->id, 'kind' => 'counted', 'units' => '0'],
        ]]);
    }

    public function test_inventory_roles_do_not_gain_a_sales_feed_and_other_restaurants_are_excluded(): void
    {
        $this->getJson(self::PATH)->assertUnauthorized();
        $this->actingAs(User::factory()->withRole(Role::Accountant)->create())->getJson(self::PATH)->assertForbidden();
        $this->actingAs(User::factory()->withRole(Role::Kitchen)->create())->getJson(self::PATH)->assertForbidden();

        $visible = $this->product('Local');
        $foreign = $this->product('Otro local');
        DB::table('restaurants')->insert(['id' => 2, 'name' => 'Other restaurant', 'slug' => 'other-restaurant']);
        DB::table('categories')->where('id', $foreign->category_id)->update(['restaurant_id' => 2]);
        DB::table('products')->where('id', $foreign->id)->update(['restaurant_id' => 2]);

        $this->actingAs(User::factory()->withRole(Role::Cashier)->create())
            ->getJson(self::PATH)->assertOk()->assertExactJson(['data' => [
                ['product_id' => $visible->id, 'kind' => 'unknown', 'units' => null],
            ]]);
    }

    private function product(string $name, bool $available = true): Product
    {
        $slug = Str::slug($name);
        $category = Category::query()->create(['name' => $name, 'slug' => $slug]);

        return Product::query()->create(['category_id' => $category->id, 'name' => $name, 'slug' => $slug, 'pricing_family' => 'unit', 'unit_price' => 3000, 'half_dozen_price' => 3000, 'dozen_price' => 3000, 'is_available' => $available]);
    }

    private function item(string $name, string $unitCode, string $family): InventoryItem
    {
        $unit = InventoryUnit::query()->where('code', $unitCode)->sole();
        $category = InventoryCategory::query()->create(['name' => $name]);

        return InventoryItem::query()->create(['inventory_category_id' => $category->id, 'name' => $name, 'tracks_stock' => true, 'unit_family' => $family, 'base_unit_id' => $unit->id, 'default_input_unit_id' => $unit->id, 'quantity_precision' => 6, 'is_active' => true, 'order_consumption_enabled' => true]);
    }

    /** @return array{inventory_item_id:int, quantity:string, unit_id:int} */
    private function stockComponent(InventoryItem $item, string $quantity): array
    {
        return ['inventory_item_id' => $item->id, 'quantity' => $quantity, 'unit_id' => $item->base_unit_id];
    }

    /** @param list<array{inventory_item_id:int, quantity:string, unit_id:int}> $components */
    private function configure(User $owner, Product $product, array $components): void
    {
        app(ConfigureProductInventoryConsumption::class)->execute($product->id, 'consume', $components, $owner->id);
    }

    private function receive(User $owner, InventoryItem $item, string $quantity): void
    {
        app(RecordInventoryTransaction::class)->execute(new InventoryTransactionData(InventoryTransactionType::Adjustment, CarbonImmutable::today(), [new InventoryMovementData($item->id, $quantity, 7500)], InventorySourceType::Adjustment, (string) Str::uuid()), $owner->id);
    }
}
