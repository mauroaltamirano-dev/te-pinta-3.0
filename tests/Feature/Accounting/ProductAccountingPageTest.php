<?php

namespace Tests\Feature\Accounting;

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
use App\Modules\Management\Actions\CreatePurchase;
use App\Modules\Management\Data\PurchaseData;
use App\Modules\Management\Data\PurchaseLineData;
use App\Modules\Management\Enums\PurchasePriceMode;
use App\Modules\Management\Models\Wallet;
use App\Modules\Orders\Actions\CreateOrder;
use App\Modules\Orders\Actions\UpdateOrderStatus;
use App\Modules\Orders\Data\OrderCheckoutData;
use App\Modules\Orders\Enums\DeliveryPeriod;
use App\Modules\Orders\Enums\DeliveryType;
use App\Modules\Orders\Enums\OrderCondition;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\PaymentStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Products\Models\Category;
use App\Modules\Products\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ProductAccountingPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private InventoryUnit $gram;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->administrator()->create();
        $this->gram = InventoryUnit::query()->where('code', 'g')->sole();
    }

    public function test_requires_finance_view_permission(): void
    {
        ['product' => $product] = $this->sellableProduct('Salteña', receiptCost: 10_000);

        $this->get(route('admin.accounting.product', ['product' => $product->id]))
            ->assertRedirect(route('login'));

        $this->actingAs(User::factory()->withRole(Role::Kitchen)->create())
            ->get(route('admin.accounting.product', ['product' => $product->id]))
            ->assertForbidden();
    }

    public function test_shows_per_product_sales_purchases_profit_and_period_filter(): void
    {
        ['product' => $product, 'item' => $component] = $this->sellableProduct('Salteña', receiptCost: 10_000);
        $wallet = Wallet::query()->create(['name' => 'Caja', 'sort_order' => 1]);
        $unrelated = $this->inventoryItem('Servilletas');

        // In-period activity (August): one delivered order of 3 units and two purchases.
        $this->deliver($product, '2026-08-10');
        $this->purchase($wallet, $component, '3', 6_000, '2026-08-10');
        $this->purchase($wallet, $unrelated, '10', 9_999, '2026-08-12');

        // Out-of-period activity (July): must be excluded by the period filter.
        $this->deliver($product, '2026-07-05');
        $this->purchase($wallet, $component, '5', 4_000, '2026-07-05');

        $this->travelTo(CarbonImmutable::parse('2026-08-19 15:00:00'));

        // Request the month explicitly: the default period is now "desde el último cierre", so this
        // test pins the calendar month to keep exercising period filtering (July must be excluded).
        $response = $this->actingAs(User::factory()->withRole(Role::Accountant)->create())
            ->get(route('admin.accounting.product', ['product' => $product->id, 'period' => 'month']));

        $response->assertOk();
        $report = $response->viewData('page')['props']['report'];

        // Subject and period.
        $this->assertSame($product->id, $report['product']['id']);
        $this->assertSame('Salteña', $report['product']['name']);
        $this->assertSame('month', $report['period']);
        $this->assertSame('2026-08-01', $report['range']['start_date']);
        $this->assertSame('2026-08-31', $report['range']['end_date']);

        // Sales (snapshots): only the August order's 3 units count.
        $this->assertSame(3, $report['sales']['units_count']);
        $this->assertGreaterThan(0, $report['sales']['revenue_total']);

        // Sales over time: one bucket per August day, zero-filled, summing to the period total.
        $this->assertCount(31, $report['sales']['evolution']);
        $day = collect($report['sales']['evolution'])->firstWhere('bucket', '2026-08-10');
        $this->assertSame(3, $day['units_count']);
        $this->assertSame($report['sales']['revenue_total'], $day['revenue_total']);
        $this->assertSame(3, array_sum(array_column($report['sales']['evolution'], 'units_count')));
        $this->assertSame(
            $report['sales']['revenue_total'],
            array_sum(array_column($report['sales']['evolution'], 'revenue_total')),
        );

        // Cost/profit: historical COGS of the August delivery (165 g at 10 pesos/g), derived profit.
        $this->assertSame(1_650, $report['cost']['cogs_total']);
        $this->assertFalse($report['cost']['cost_incomplete']);
        $this->assertSame($report['sales']['revenue_total'] - 1_650, $report['cost']['profit_total']);

        // Purchases map the product to its consumption components; unrelated items and
        // out-of-period purchases are excluded.
        $this->assertSame(
            [['item_id' => $component->id, 'item_name' => 'Relleno Salteña']],
            $report['purchases']['mapping'],
        );
        $this->assertCount(1, $report['purchases']['items']);
        $this->assertSame($component->id, $report['purchases']['items'][0]['inventory_item_id']);
        $this->assertSame(1, $report['purchases']['items'][0]['purchase_count']);
        $this->assertSame(6_000, $report['purchases']['items'][0]['total_spend']);
        $this->assertSame(6_000, $report['purchases']['total_spend']);
    }

    public function test_period_filter_is_validated(): void
    {
        ['product' => $product] = $this->sellableProduct('Salteña', receiptCost: 10_000);

        $this->actingAs(User::factory()->withRole(Role::Accountant)->create())
            ->get(route('admin.accounting.product', ['product' => $product->id, 'period' => 'rolling']))
            ->assertSessionHasErrors('period');
    }

    /** @return array{product: Product, item: InventoryItem} */
    private function sellableProduct(string $name, ?int $receiptCost): array
    {
        $this->sequence++;
        $category = Category::query()->create(['name' => $name, 'slug' => 'drill-'.$this->sequence.'-'.Str::uuid()]);
        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => 'drill-product-'.$this->sequence.'-'.Str::uuid(),
            'pricing_family' => 'unit',
            'unit_price' => 2_500,
            'half_dozen_price' => 2_500,
            'dozen_price' => 2_500,
            'is_available' => true,
        ]);

        $item = $this->inventoryItem('Relleno '.$name, kind: 'semi_finished', consumption: true);

        if ($receiptCost !== null) {
            app(RecordInventoryTransaction::class)->execute(new InventoryTransactionData(
                InventoryTransactionType::Adjustment,
                CarbonImmutable::parse('2026-07-01'),
                [new InventoryMovementData($item->id, '1000', $receiptCost)],
                InventorySourceType::Adjustment,
                (string) Str::uuid(),
            ), $this->admin->id);
        }

        app(ConfigureProductInventoryConsumption::class)->execute(
            $product->id,
            'consume',
            [['inventory_item_id' => $item->id, 'quantity' => '55', 'unit_id' => $this->gram->id]],
            $this->admin->id,
        );

        return ['product' => $product, 'item' => $item];
    }

    private function inventoryItem(string $name, string $kind = 'raw_material', bool $consumption = false): InventoryItem
    {
        $this->sequence++;
        $category = InventoryCategory::query()->create(['name' => 'Físico '.$this->sequence]);

        return InventoryItem::query()->create([
            'inventory_category_id' => $category->id,
            'name' => $name,
            'tracks_stock' => true,
            'unit_family' => 'weight',
            'base_unit_id' => $this->gram->id,
            'default_input_unit_id' => $this->gram->id,
            'quantity_precision' => 6,
            'is_active' => true,
            'kind' => $kind,
            'order_consumption_enabled' => $consumption,
        ]);
    }

    private function deliver(Product $product, string $date): Order
    {
        $this->travelTo(CarbonImmutable::parse($date.' 12:00:00'));

        $order = app(CreateOrder::class)->execute(new OrderCheckoutData(
            items: [['product_id' => $product->id, 'quantity' => 3]],
            addons: [],
            condition: OrderCondition::Cooked,
            deliveryType: DeliveryType::Pickup,
            deliveryPeriod: DeliveryPeriod::Night,
            deliveryDate: $date,
            deliveryTime: null,
            deliveryAddress: null,
            notes: null,
            customerId: null,
            customerName: 'Cliente',
            customerPhone: null,
            customerPhoneNormalized: null,
            customerAddress: null,
            paymentStatus: PaymentStatus::Unpaid,
        ), OrderSource::Pos, $this->admin->id);

        app(UpdateOrderStatus::class)->execute($order, OrderStatus::Delivered, $this->admin->id);

        return $order;
    }

    private function purchase(Wallet $wallet, InventoryItem $item, string $quantity, int $spend, string $date): void
    {
        app(CreatePurchase::class)->execute(new PurchaseData(
            (string) Str::uuid(), $wallet->id, CarbonImmutable::parse($date), 'Proveedor', 'Compra', 0,
            [new PurchaseLineData($item->id, null, $this->gram->id, $quantity, PurchasePriceMode::Total, $spend)],
        ), $this->admin->id);
    }
}
