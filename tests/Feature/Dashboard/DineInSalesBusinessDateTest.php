<?php

namespace Tests\Feature\Dashboard;

use App\Modules\Accounting\Support\ResolveAccountingRange;
use App\Modules\Customers\Models\Customer;
use App\Modules\Dashboard\Enums\DashboardPeriod;
use App\Modules\Dashboard\Queries\BuildOperationalDashboard;
use App\Modules\Dashboard\Queries\BuildProductSalesEvolution;
use App\Modules\Dashboard\Queries\BuildProductSalesReport;
use App\Modules\Dashboard\Queries\BuildSalesEvolution;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Orders\Models\Order;
use App\Modules\Products\Models\Category;
use App\Modules\Products\Models\Product;
use App\Modules\Restaurant\Models\DiningArea;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Dine-in (table + counter) orders carry a NULL delivery_date, so period-bounded
 * sales reports must attribute them to a derived business date:
 *   - table order  -> table_sessions.opened_at date (business tz)
 *   - counter order (no session) -> orders.created_at date (business tz)
 * while scheduled delivery/pickup orders keep behaving exactly as before.
 */
final class DineInSalesBusinessDateTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 500000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-08-19 15:00:00 UTC'));
    }

    public function test_table_order_without_delivery_date_counts_at_its_opened_at_business_date(): void
    {
        [$saltena] = $this->products();
        $customer = $this->customer();

        // Table order, delivered, no delivery_date. Session opened 2026-08-15 18:00 UTC = 15:00 local.
        $order = $this->dineInOrder($customer, status: 'delivered', total: 12_000, createdAt: '2026-08-15 18:30:00');
        $this->openTableSession($order, openedAt: '2026-08-15 18:00:00');
        $this->directItem($order, $saltena, 'Salteña', 'dozen', 1, 12);

        // Report over August must include the table order's revenue/units at 2026-08-15.
        $report = $this->app->make(BuildProductSalesReport::class)->execute('2026-08-01', '2026-08-31');
        $this->assertSame([
            ['product_id' => $saltena->id, 'name' => 'Salteña', 'units_count' => 12, 'revenue_total' => 12_000],
        ], $report);

        // Evolution (whole business) buckets it at 2026-08-15, exactly once (no double count).
        $evolution = $this->app->make(BuildSalesEvolution::class)->execute(
            DashboardPeriod::Month,
            CarbonImmutable::parse('2026-08-01'),
            CarbonImmutable::parse('2026-08-31'),
        );
        $byBucket = collect($evolution)->pluck('total', 'bucket');
        $this->assertSame(12_000, (int) $byBucket['2026-08-15']);
        $this->assertSame(12_000, collect($evolution)->sum('total'));

        // Per-product evolution agrees.
        $productEvolution = $this->app->make(BuildProductSalesEvolution::class)->execute(
            $saltena->id,
            DashboardPeriod::Month,
            CarbonImmutable::parse('2026-08-01'),
            CarbonImmutable::parse('2026-08-31'),
        );
        $this->assertSame(12_000, collect($productEvolution)->firstWhere('bucket', '2026-08-15')['revenue_total']);
        $this->assertSame(12, collect($productEvolution)->firstWhere('bucket', '2026-08-15')['units_count']);
    }

    public function test_counter_order_without_session_counts_at_its_created_at_business_date(): void
    {
        [$saltena] = $this->products();
        $customer = $this->customer();

        // Counter dine-in, no session. created 2026-08-10 12:00 UTC = 09:00 local => 2026-08-10.
        $order = $this->dineInOrder($customer, status: 'delivered', total: 9_000, createdAt: '2026-08-10 12:00:00');
        $this->directItem($order, $saltena, 'Salteña', 'dozen', 1, 12);

        $evolution = $this->app->make(BuildSalesEvolution::class)->execute(
            DashboardPeriod::Month,
            CarbonImmutable::parse('2026-08-01'),
            CarbonImmutable::parse('2026-08-31'),
        );
        $this->assertSame(9_000, (int) collect($evolution)->pluck('total', 'bucket')['2026-08-10']);
        $this->assertSame(9_000, collect($evolution)->sum('total'));
    }

    public function test_opened_at_is_converted_to_business_timezone_before_taking_the_date(): void
    {
        [$saltena] = $this->products();
        $customer = $this->customer();

        // 2026-08-16 02:00 UTC = 2026-08-15 23:00 local => business date 2026-08-15.
        $order = $this->dineInOrder($customer, status: 'delivered', total: 5_000, createdAt: '2026-08-16 02:30:00');
        $this->openTableSession($order, openedAt: '2026-08-16 02:00:00');
        $this->directItem($order, $saltena, 'Salteña', 'unit', 5, 5);

        $evolution = $this->app->make(BuildSalesEvolution::class)->execute(
            DashboardPeriod::Month,
            CarbonImmutable::parse('2026-08-01'),
            CarbonImmutable::parse('2026-08-31'),
        );
        $byBucket = collect($evolution)->pluck('total', 'bucket');
        $this->assertSame(5_000, (int) $byBucket['2026-08-15']);
        $this->assertSame(0, (int) $byBucket['2026-08-16']);
    }

    public function test_dashboard_kpis_and_range_include_dine_in_orders(): void
    {
        $customer = $this->customer();

        // Scheduled pickup today (business date = delivery_date).
        $this->scheduledOrder($customer, status: 'delivered', paymentStatus: 'paid', total: 20_000, deliveryDate: '2026-08-19');
        // Table order today by opened_at.
        $table = $this->dineInOrder($customer, status: 'delivered', paymentStatus: 'paid', total: 12_000, createdAt: '2026-08-19 17:00:00');
        $this->openTableSession($table, openedAt: '2026-08-19 17:00:00');
        // Counter order today by created_at.
        $this->dineInOrder($customer, status: 'waiting', total: 8_000, createdAt: '2026-08-19 18:00:00');

        $dashboard = $this->app->make(BuildOperationalDashboard::class)->execute(DashboardPeriod::Today);
        $this->assertSame(40_000, $dashboard['kpis']['sales_total']);
        $this->assertSame(32_000, $dashboard['kpis']['collected_total']);
        $this->assertSame(3, $dashboard['kpis']['orders_count']);

        // The "all" range MIN/MAX spans the dine-in business dates.
        $early = $this->dineInOrder($customer, status: 'delivered', total: 1_000, createdAt: '2026-06-05 14:00:00');
        $this->openTableSession($early, openedAt: '2026-06-05 14:00:00');
        [$start, $end] = $this->app->make(ResolveAccountingRange::class)->forPeriod(DashboardPeriod::All);
        $this->assertSame('2026-06-05', $start->toDateString());
        $this->assertSame('2026-08-19', $end->toDateString());
    }

    public function test_cancelled_or_deleted_dine_in_orders_are_excluded(): void
    {
        [$saltena] = $this->products();
        $customer = $this->customer();

        $cancelled = $this->dineInOrder($customer, status: 'cancelled', total: 50_000, createdAt: '2026-08-12 15:00:00');
        $this->openTableSession($cancelled, openedAt: '2026-08-12 15:00:00');
        $this->directItem($cancelled, $saltena, 'Salteña', 'dozen', 1, 12);

        $deleted = $this->dineInOrder($customer, status: 'delivered', total: 60_000, createdAt: '2026-08-13 15:00:00');
        $this->openTableSession($deleted, openedAt: '2026-08-13 15:00:00');
        $this->directItem($deleted, $saltena, 'Salteña', 'dozen', 1, 12);
        $deleted->delete();

        $report = $this->app->make(BuildProductSalesReport::class)->execute('2026-08-01', '2026-08-31');
        $this->assertSame([], $report);

        $evolution = $this->app->make(BuildSalesEvolution::class)->execute(
            DashboardPeriod::Month,
            CarbonImmutable::parse('2026-08-01'),
            CarbonImmutable::parse('2026-08-31'),
        );
        $this->assertSame(0, collect($evolution)->sum('total'));
    }

    public function test_scheduled_delivery_date_wins_over_session_and_range_bounds_are_inclusive(): void
    {
        $customer = $this->customer();

        // Scheduled orders whose delivery_date lands exactly on each range bound.
        // A session opened in a different month must NOT move them: delivery_date wins.
        foreach (['2026-08-01', '2026-08-31'] as $date) {
            $order = $this->scheduledOrder($customer, status: 'delivered', total: 12_000, deliveryDate: $date);
            $this->openTableSession($order, openedAt: '2026-07-15 02:00:00');
        }

        $totals = collect($this->app->make(BuildSalesEvolution::class)->execute(
            DashboardPeriod::Month,
            CarbonImmutable::parse('2026-08-01'),
            CarbonImmutable::parse('2026-08-31'),
        ))->pluck('total', 'bucket');

        $this->assertSame(12_000, (int) $totals['2026-08-01']);
        $this->assertSame(12_000, (int) $totals['2026-08-31']);
        $this->assertSame(24_000, (int) $totals->sum());
    }

    // --- fixtures -----------------------------------------------------------

    private function customer(): Customer
    {
        return Customer::query()->create(['name' => 'Cliente Dine-in '.(++$this->sequence)]);
    }

    /** @return array{Product} */
    private function products(): array
    {
        $category = Category::query()->create([
            'name' => 'Empanadas',
            'slug' => 'dine-in-sales-'.(++$this->sequence),
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return [Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Salteña',
            'slug' => 'dine-in-product-'.(++$this->sequence),
            'unit_price' => 1_000,
            'half_dozen_price' => 5_000,
            'dozen_price' => 9_000,
            'is_available' => true,
            'sort_order' => 1,
        ])];
    }

    private function scheduledOrder(
        Customer $customer,
        string $status,
        int $total,
        string $deliveryDate,
        string $paymentStatus = 'unpaid',
        string $deliveryType = 'pickup',
    ): Order {
        return Order::query()->forceCreate([
            'public_id' => 'TP-'.(++$this->sequence),
            'source' => 'admin',
            'customer_id' => $customer->id,
            'customer_name_snapshot' => $customer->name,
            'status' => $status,
            'payment_status' => $paymentStatus,
            'payment_method' => $paymentStatus === 'paid' ? 'cash' : null,
            'condition' => 'raw',
            'delivery_type' => $deliveryType,
            'delivery_period' => 'night',
            'delivery_date' => $deliveryDate,
            'delivery_time' => null,
            'delivery_address_snapshot' => $deliveryType === 'delivery' ? 'Calle 123' : null,
            'shipping_fee_snapshot' => 0,
            'items_subtotal' => $total,
            'total' => $total,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function dineInOrder(
        Customer $customer,
        string $status,
        int $total,
        string $createdAt,
        string $paymentStatus = 'unpaid',
    ): Order {
        return Order::query()->forceCreate([
            'public_id' => 'TP-'.(++$this->sequence),
            'source' => 'pos',
            'customer_id' => $customer->id,
            'customer_name_snapshot' => $customer->name,
            'status' => $status,
            'payment_status' => $paymentStatus,
            'payment_method' => $paymentStatus === 'paid' ? 'cash' : null,
            'condition' => 'cooked',
            'delivery_type' => 'dine_in',
            'delivery_period' => null,
            'delivery_date' => null,
            'delivery_time' => null,
            'delivery_address_snapshot' => null,
            'shipping_fee_snapshot' => 0,
            'items_subtotal' => $total,
            'total' => $total,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function openTableSession(Order $order, string $openedAt): void
    {
        $area = DiningArea::query()->create([
            'name' => 'Area '.(++$this->sequence),
            'width' => 1600,
            'height' => 1000,
            'is_active' => true,
        ]);
        $table = $area->tables()->create([
            'code' => 'M'.(++$this->sequence),
            'shape' => 'rectangle',
            'position_x' => '0.1000',
            'position_y' => '0.1000',
            'width' => '0.1000',
            'height' => '0.1000',
            'rotation' => 0,
            'is_active' => true,
        ]);
        $waiter = User::factory()->withRole(Role::Waiter)->create(['name' => 'Mozo '.$this->sequence]);

        DB::table('table_sessions')->insert([
            'dining_table_id' => $table->id,
            'order_id' => $order->id,
            'waiter_id' => $waiter->id,
            'status' => 'open',
            'opened_at' => $openedAt,
            'created_at' => $openedAt,
            'updated_at' => $openedAt,
        ]);
    }

    private function directItem(
        Order $order,
        Product $product,
        string $snapshotName,
        string $pricingMode,
        int $quantity,
        int $units,
    ): void {
        $lineTotal = $units * 1_000;
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $snapshotName,
            'pricing_mode' => $pricingMode,
            'quantity' => $quantity,
            'units_count' => $units,
            'unit_price' => $lineTotal,
            'line_total' => $lineTotal,
            'regular_price_total' => $lineTotal,
            'savings' => 0,
        ]);
    }
}
