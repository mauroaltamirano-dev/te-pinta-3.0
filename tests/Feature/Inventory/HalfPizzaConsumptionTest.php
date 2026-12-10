<?php

namespace Tests\Feature\Inventory;

use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\ConfigureProductInventoryConsumption;
use App\Modules\Inventory\Models\DerivedProductConsumption;
use App\Modules\Inventory\Models\InventoryCategory;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\InventoryUnit;
use App\Modules\Inventory\Models\OrderInventoryConsumptionComponent;
use App\Modules\Inventory\Models\ProductInventoryConsumptionDefinition;
use App\Modules\Inventory\Queries\ProductsWithoutConsumption;
use App\Modules\Orders\Actions\CreateOrder;
use App\Modules\Orders\Actions\UpdateOrderStatus;
use App\Modules\Orders\Data\OrderCheckoutData;
use App\Modules\Orders\Enums\DeliveryType;
use App\Modules\Orders\Enums\OrderCondition;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\PaymentStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Products\Actions\CreateProduct;
use App\Modules\Products\Actions\UpdateProduct;
use App\Modules\Products\Data\ProductData;
use App\Modules\Products\Enums\ProductPricingFamily;
use App\Modules\Products\Models\Category;
use App\Modules\Products\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class HalfPizzaConsumptionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private InventoryUnit $gram;

    private InventoryItem $cheese;

    private Product $whole;

    private Product $half;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->administrator()->create();
        $this->gram = InventoryUnit::query()->where('code', 'g')->sole();
        $this->cheese = $this->item('Muzzarella', 3);
        $category = Category::query()->create(['name' => 'Pizzas', 'slug' => 'pizzas']);
        $this->whole = $this->product($category, 'Pizza Especial', 18000);
        $this->half = $this->product($category, 'Pizza Especial 1/2', 10000, $this->whole);
    }

    public function test_whole_and_half_in_one_order_consume_full_and_half_and_cancelling_restores_stock(): void
    {
        $this->configure($this->whole, [[$this->cheese, '200']]);
        $this->assertSame([], app(ProductsWithoutConsumption::class)->names([$this->whole->id, $this->half->id]));
        $order = $this->order([[$this->whole, 1], [$this->half, 2]]);
        app(UpdateOrderStatus::class)->execute($order, OrderStatus::Delivered, $this->admin->id);

        $consumed = OrderInventoryConsumptionComponent::query()->orderBy('product_id')->pluck('consumed_base_quantity', 'product_id');
        $this->assertEquals(200, $consumed[$this->whole->id]);
        $this->assertEquals(200, $consumed[$this->half->id], 'two halves = one whole, each half is 100 g');
        $this->assertEquals(-400, (float) DB::table('inventory_stock_movements')->sum('quantity'));

        app(UpdateOrderStatus::class)->execute($order->fresh(), OrderStatus::Cancelled, $this->admin->id);
        $this->assertEquals(0, (float) DB::table('inventory_stock_movements')->sum('quantity'));
        $this->assertSame(1, OrderInventoryConsumptionComponent::query()->where('product_id', $this->half->id)->count());
    }

    public function test_two_halves_of_different_varieties_each_use_their_own_whole(): void
    {
        $napo = $this->product($this->whole->category, 'Pizza Napolitana', 17000);
        $napoHalf = $this->product($this->whole->category, 'Pizza Napolitana 1/2', 9000, $napo);
        $tomato = $this->item('Tomate', 3);
        $this->configure($this->whole, [[$this->cheese, '200']]);
        $this->configure($napo, [[$this->cheese, '150'], [$tomato, '80']]);
        app(UpdateOrderStatus::class)->execute($this->order([[$this->half, 1], [$napoHalf, 1]]), OrderStatus::Delivered, $this->admin->id);

        $byItem = fn (int $item): float => (float) OrderInventoryConsumptionComponent::query()->where('inventory_item_id', $item)->sum('consumed_base_quantity');
        $this->assertEquals(175, $byItem($this->cheese->id));
        $this->assertEquals(40, $byItem($tomato->id));
    }

    public function test_versioning_the_whole_regenerates_the_half_and_old_orders_keep_their_snapshot(): void
    {
        $this->configure($this->whole, [[$this->cheese, '200']]);
        app(UpdateOrderStatus::class)->execute($this->order([[$this->half, 1]]), OrderStatus::Delivered, $this->admin->id);

        $this->configure($this->whole, [[$this->cheese, '300']]);
        $definition = ProductInventoryConsumptionDefinition::query()->where('product_id', $this->half->id)->sole();
        $this->assertCount(2, $definition->versions);
        $this->assertEquals(150, $definition->currentVersion->components->sole()->base_quantity);
        $this->assertSame($this->currentVersionId($this->whole), DerivedProductConsumption::query()->where('product_id', $this->half->id)->sole()->source_version_id);
        $this->assertEquals(100, OrderInventoryConsumptionComponent::query()->where('product_id', $this->half->id)->sole()->consumed_base_quantity);

        app(UpdateOrderStatus::class)->execute($this->order([[$this->half, 1]]), OrderStatus::Delivered, $this->admin->id);
        $this->assertEquals([100.0, 150.0], OrderInventoryConsumptionComponent::query()->orderBy('id')->pluck('consumed_base_quantity')->map(fn ($v): float => (float) $v)->all());
    }

    public function test_a_half_with_manual_consumption_is_never_overwritten(): void
    {
        $box = $this->item('Caja', 3);
        $this->configure($this->half, [[$this->cheese, '90'], [$box, '1']]);
        $this->configure($this->whole, [[$this->cheese, '200']]);
        $this->configure($this->whole, [[$this->cheese, '400']]);

        $definition = ProductInventoryConsumptionDefinition::query()->where('product_id', $this->half->id)->sole();
        $this->assertCount(1, $definition->versions);
        $this->assertEquals(['90', '1'], $definition->currentVersion->components->map(fn ($c): string => (string) (float) $c->quantity)->all());
        $this->assertSame(0, DerivedProductConsumption::query()->count());
    }

    public function test_hand_editing_a_derived_half_makes_it_manual_from_then_on(): void
    {
        $this->configure($this->whole, [[$this->cheese, '200']]);
        $this->assertSame(1, DerivedProductConsumption::query()->count());
        $this->configure($this->half, [[$this->cheese, '120']]);
        $this->assertSame(0, DerivedProductConsumption::query()->count());
        $this->configure($this->whole, [[$this->cheese, '500']]);

        $current = ProductInventoryConsumptionDefinition::query()->where('product_id', $this->half->id)->sole()->currentVersion;
        $this->assertEquals(120, $current->components->sole()->base_quantity);
    }

    public function test_a_half_that_does_not_fit_the_item_precision_fails_loudly_and_saves_nothing(): void
    {
        $whole = $this->item('Sal gruesa', 0);
        $this->configure($this->whole, [[$this->cheese, '200']]);
        $before = $this->currentVersionId($this->whole);

        try {
            $this->configure($this->whole, [[$this->cheese, '200'], [$whole, '25']]);
            $this->fail('Expected a validation error');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('la mitad de 25 g de Sal gruesa no entra en la precisión', $e->errors()['components'][0]);
        }

        $this->assertSame($before, $this->currentVersionId($this->whole));
        $this->assertSame(1, ProductInventoryConsumptionDefinition::query()->where('product_id', $this->whole->id)->sole()->versions()->count());
        $this->assertEquals(100, ProductInventoryConsumptionDefinition::query()->where('product_id', $this->half->id)->sole()->currentVersion->components->sole()->base_quantity);
    }

    public function test_backfill_command_derives_halves_created_before_the_feature_idempotently(): void
    {
        $napo = $this->product($this->whole->category, 'Pizza Napolitana', 17000);
        $this->configure($napo, [[$this->cheese, '150']]);
        $napoHalf = $this->product($this->whole->category, 'Pizza Napolitana 1/2', 9000, $napo);
        $this->assertNull(ProductInventoryConsumptionDefinition::query()->where('product_id', $napoHalf->id)->first());

        $this->artisan('inventory:sync-half-pizza-consumption', ['--actor' => $this->admin->id, '--dry-run' => true])->assertSuccessful();
        $this->assertNull(ProductInventoryConsumptionDefinition::query()->where('product_id', $napoHalf->id)->first());

        $this->artisan('inventory:sync-half-pizza-consumption', ['--actor' => $this->admin->id])->assertSuccessful();
        $definition = ProductInventoryConsumptionDefinition::query()->where('product_id', $napoHalf->id)->sole();
        $this->assertEquals(75, $definition->currentVersion->components->sole()->base_quantity);

        $this->artisan('inventory:sync-half-pizza-consumption', ['--actor' => $this->admin->id])->assertSuccessful();
        $this->assertCount(1, $definition->fresh()->versions);
        $this->artisan('inventory:sync-half-pizza-consumption')->assertFailed();
    }

    public function test_creating_a_half_linked_to_an_already_configured_whole_derives_it_on_save(): void
    {
        $napo = $this->product($this->whole->category, 'Pizza Napolitana', 17000);
        $this->configure($napo, [[$this->cheese, '150']]);

        $half = app(CreateProduct::class)->execute($this->halfData('Pizza Napolitana 1/2', 9000, $napo), null, $this->admin->id);

        $definition = ProductInventoryConsumptionDefinition::query()->where('product_id', $half->id)->sole();
        $this->assertEquals(75, $definition->currentVersion->components->sole()->base_quantity);
        $this->assertSame($napo->id, DerivedProductConsumption::query()->where('product_id', $half->id)->sole()->source_product_id);
    }

    public function test_linking_an_existing_product_to_an_already_configured_whole_derives_it_on_save(): void
    {
        $this->configure($this->whole, [[$this->cheese, '200']]);
        $loose = $this->product($this->whole->category, 'Pizza Suelta 1/2', 9000);
        $this->assertNull(ProductInventoryConsumptionDefinition::query()->where('product_id', $loose->id)->first());

        app(UpdateProduct::class)->execute($loose, $this->halfData('Pizza Suelta 1/2', 9000, $this->whole), null, $this->admin->id);

        $definition = ProductInventoryConsumptionDefinition::query()->where('product_id', $loose->id)->sole();
        $this->assertEquals(100, $definition->currentVersion->components->sole()->base_quantity);
        $this->assertSame($this->whole->id, DerivedProductConsumption::query()->where('product_id', $loose->id)->sole()->source_product_id);
    }

    public function test_saving_a_half_never_overwrites_a_manual_definition(): void
    {
        $box = $this->item('Caja', 3);
        $this->configure($this->half, [[$this->cheese, '90'], [$box, '1']]);
        $this->configure($this->whole, [[$this->cheese, '200']]);
        $this->assertSame(0, DerivedProductConsumption::query()->count());

        app(UpdateProduct::class)->execute($this->half, $this->halfData('Pizza Especial 1/2 renombrada', 10000, $this->whole), null, $this->admin->id);

        $definition = ProductInventoryConsumptionDefinition::query()->where('product_id', $this->half->id)->sole();
        $this->assertCount(1, $definition->versions);
        $this->assertEquals(['90', '1'], $definition->currentVersion->components->map(fn ($c): string => (string) (float) $c->quantity)->all());
        $this->assertSame(0, DerivedProductConsumption::query()->count());
    }

    public function test_a_precision_misfit_on_save_rolls_back_the_whole_product_save(): void
    {
        // A fresh whole with no linked half yet, so configuring it with the odd component succeeds.
        $napo = $this->product($this->whole->category, 'Pizza Napolitana', 17000);
        $salt = $this->item('Sal gruesa', 0);
        $this->configure($napo, [[$this->cheese, '200'], [$salt, '25']]);
        $before = Product::query()->count();

        try {
            app(CreateProduct::class)->execute($this->halfData('Pizza Napolitana 1/2', 9000, $napo), null, $this->admin->id);
            $this->fail('Expected a validation error');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('la mitad de 25 g de Sal gruesa no entra en la precisión', $e->errors()['components'][0]);
        }

        $this->assertSame($before, Product::query()->count());
        $this->assertSame(0, Product::query()->where('name', 'Pizza Napolitana 1/2')->count());
    }

    public function test_saving_a_non_half_product_derives_nothing(): void
    {
        $this->configure($this->whole, [[$this->cheese, '200']]);
        $derivedBefore = DerivedProductConsumption::query()->count();

        $plain = app(CreateProduct::class)->execute($this->halfData('Pizza Entera Nueva', 15000, null), null, $this->admin->id);

        $this->assertNull(ProductInventoryConsumptionDefinition::query()->where('product_id', $plain->id)->first());
        $this->assertSame($derivedBefore, DerivedProductConsumption::query()->count());
    }

    private function halfData(string $name, int $price, ?Product $whole): ProductData
    {
        return new ProductData(
            name: $name, slug: null, description: null, longDescription: null, publicIngredients: null,
            categoryId: $this->whole->category_id, tagIds: [], pricingFamily: ProductPricingFamily::Unit,
            unitPrice: $price, halfDozenPrice: $price, dozenPrice: $price, isAvailable: true, sortOrder: 1,
            removeImage: false, pizzaWholeProductId: $whole?->id, pizzaWholeProductProvided: true,
        );
    }

    /** @param list<array{0: InventoryItem, 1: string}> $components */
    private function configure(Product $product, array $components): void
    {
        app(ConfigureProductInventoryConsumption::class)->execute($product->id, 'consume', array_map(fn (array $c): array => ['inventory_item_id' => $c[0]->id, 'quantity' => $c[1], 'unit_id' => $this->gram->id], $components), $this->admin->id);
    }

    private function currentVersionId(Product $product): int
    {
        return (int) ProductInventoryConsumptionDefinition::query()->where('product_id', $product->id)->sole()->current_version_id;
    }

    private function item(string $name, int $precision): InventoryItem
    {
        $category = InventoryCategory::query()->firstOrCreate(['name' => 'Insumos']);

        return InventoryItem::query()->create(['inventory_category_id' => $category->id, 'name' => $name, 'tracks_stock' => true, 'unit_family' => 'weight', 'base_unit_id' => $this->gram->id, 'default_input_unit_id' => $this->gram->id, 'quantity_precision' => $precision, 'is_active' => true, 'kind' => 'raw_material', 'order_consumption_enabled' => true]);
    }

    private function product(Category $category, string $name, int $price, ?Product $whole = null): Product
    {
        return Product::query()->create(['category_id' => $category->id, 'pizza_whole_product_id' => $whole?->id, 'name' => $name, 'slug' => str($name)->slug()->toString(), 'pricing_family' => 'unit', 'unit_price' => $price, 'half_dozen_price' => $price, 'dozen_price' => $price, 'is_available' => true]);
    }

    /** @param list<array{0: Product, 1: int}> $lines */
    private function order(array $lines): Order
    {
        return app(CreateOrder::class)->execute(new OrderCheckoutData(items: array_map(fn (array $l): array => ['product_id' => $l[0]->id, 'quantity' => $l[1]], $lines), addons: [], condition: OrderCondition::Cooked, deliveryType: DeliveryType::DineIn, deliveryPeriod: null, deliveryDate: null, deliveryTime: null, deliveryAddress: null, notes: null, customerId: null, customerName: null, customerPhone: null, customerPhoneNormalized: null, customerAddress: null, paymentStatus: PaymentStatus::Unpaid), OrderSource::Pos, $this->admin->id);
    }
}
