<?php

namespace Tests\Feature\Inventory;

use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\ConfigureProductInventoryConsumption;
use App\Modules\Inventory\Actions\RecordInventoryTransaction;
use App\Modules\Inventory\Actions\ReverseOrderInventoryConsumption;
use App\Modules\Inventory\Data\InventoryMovementData;
use App\Modules\Inventory\Data\InventoryTransactionData;
use App\Modules\Inventory\Enums\InventorySourceType;
use App\Modules\Inventory\Enums\InventoryTransactionType;
use App\Modules\Inventory\Models\InventoryCategory;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\InventoryUnit;
use App\Modules\Inventory\Queries\BuildProductCogsReport;
use App\Modules\Orders\Actions\CreateOrder;
use App\Modules\Orders\Actions\UpdateOrderStatus;
use App\Modules\Orders\Data\OrderCheckoutData;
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

final class ProductCogsReportTest extends TestCase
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

    public function test_sums_historical_cogs_per_product_excluding_reversed_and_flagging_unknown(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-08-10 12:00:00'));

        $a = $this->sellableProduct('Empanada A', receiptCost: 10_000); // 1650 COGS
        $b = $this->sellableProduct('Empanada B', receiptCost: 20_000); // 3300 COGS
        $unknown = $this->sellableProduct('Empanada C', receiptCost: null); // unknown cost
        $reversed = $this->sellableProduct('Empanada D', receiptCost: 10_000);

        $this->deliver($a['product']);
        $this->deliver($b['product']);
        $this->deliver($unknown['product']);

        $order = $this->deliver($reversed['product']);
        app(UpdateOrderStatus::class)->execute($order->fresh(), OrderStatus::Cancelled, $this->admin->id);
        app(ReverseOrderInventoryConsumption::class)->execute($order->id, CarbonImmutable::parse('2026-08-10'), $this->admin->id);

        $report = $this->app->make(BuildProductCogsReport::class)->execute();

        $this->assertSame([
            ['product_id' => $b['product']->id, 'name' => 'Empanada B', 'cogs_total' => 3_300, 'cost_incomplete' => false],
            ['product_id' => $a['product']->id, 'name' => 'Empanada A', 'cogs_total' => 1_650, 'cost_incomplete' => false],
            ['product_id' => $unknown['product']->id, 'name' => 'Empanada C', 'cogs_total' => 0, 'cost_incomplete' => true],
        ], $report);
    }

    public function test_period_filter_uses_consumption_effective_date(): void
    {
        $inPeriod = $this->sellableProduct('Dentro', receiptCost: 10_000);
        $outOfPeriod = $this->sellableProduct('Fuera', receiptCost: 10_000);

        $this->travelTo(CarbonImmutable::parse('2026-08-10 12:00:00'));
        $this->deliver($inPeriod['product']);

        $this->travelTo(CarbonImmutable::parse('2026-07-01 12:00:00'));
        $this->deliver($outOfPeriod['product']);

        $report = $this->app->make(BuildProductCogsReport::class)->execute('2026-08-01', '2026-08-31');

        $this->assertSame([
            ['product_id' => $inPeriod['product']->id, 'name' => 'Dentro', 'cogs_total' => 1_650, 'cost_incomplete' => false],
        ], $report);
    }

    /** @return array{product: Product, item: InventoryItem} */
    private function sellableProduct(string $name, ?int $receiptCost): array
    {
        $this->sequence++;
        $category = Category::query()->create(['name' => $name, 'slug' => 'cogs-'.$this->sequence.'-'.Str::uuid()]);
        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => 'cogs-product-'.$this->sequence.'-'.Str::uuid(),
            'pricing_family' => 'unit',
            'unit_price' => 2_500,
            'half_dozen_price' => 2_500,
            'dozen_price' => 2_500,
            'is_available' => true,
        ]);

        $inventoryCategory = InventoryCategory::query()->create(['name' => 'Físico '.$this->sequence]);
        $item = InventoryItem::query()->create([
            'inventory_category_id' => $inventoryCategory->id,
            'name' => 'Relleno '.$name,
            'tracks_stock' => true,
            'unit_family' => 'weight',
            'base_unit_id' => $this->gram->id,
            'default_input_unit_id' => $this->gram->id,
            'quantity_precision' => 6,
            'is_active' => true,
            'kind' => 'semi_finished',
            'order_consumption_enabled' => true,
        ]);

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

    private function deliver(Product $product): Order
    {
        $order = app(CreateOrder::class)->execute(new OrderCheckoutData(
            items: [['product_id' => $product->id, 'quantity' => 3]],
            addons: [],
            condition: OrderCondition::Cooked,
            deliveryType: DeliveryType::DineIn,
            deliveryPeriod: null,
            deliveryDate: null,
            deliveryTime: null,
            deliveryAddress: null,
            notes: null,
            customerId: null,
            customerName: null,
            customerPhone: null,
            customerPhoneNormalized: null,
            customerAddress: null,
            paymentStatus: PaymentStatus::Unpaid,
        ), OrderSource::Pos, $this->admin->id);

        app(UpdateOrderStatus::class)->execute($order, OrderStatus::Delivered, $this->admin->id);

        return $order;
    }
}
