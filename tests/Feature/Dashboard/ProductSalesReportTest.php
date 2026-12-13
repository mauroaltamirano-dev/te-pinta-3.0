<?php

namespace Tests\Feature\Dashboard;

use App\Modules\Customers\Models\Customer;
use App\Modules\Dashboard\Queries\BuildProductSalesReport;
use App\Modules\Orders\Models\Order;
use App\Modules\Products\Models\Category;
use App\Modules\Products\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProductSalesReportTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 700000;

    public function test_lists_units_and_revenue_per_product_from_order_snapshots(): void
    {
        [$saltena, $caprese, $humita] = $this->products();
        $customer = $this->customer();

        // Direct dozen of salteñas: 12 units, 12.000 revenue.
        $order = $this->order($customer, status: 'delivered', deliveryDate: '2026-08-10');
        $this->directItem($order, $saltena, 'Salteña histórica', 'dozen', 1, 12);
        $this->directItem($order, $caprese, 'Caprese', 'half_dozen', 1, 6);

        $unitProduct = $this->product('Bebida histórica', 4);
        $this->directItem($order, $unitProduct, 'Bebida histórica', 'unit', 2, 2);

        // Combined dozen 12.000: 7 salteñas + 5 humitas. Revenue splits 7000 / 5000.
        $this->combinedDozen($order, 12_000, [
            [$saltena, 'Salteña histórica', 7],
            [$humita, 'Humita', 5],
        ]);

        // The current catalog name and soft-delete must not change the report.
        $saltena->update(['name' => 'Nombre actual distinto']);
        $saltena->delete();

        $report = $this->app->make(BuildProductSalesReport::class)->execute();

        $this->assertSame([
            ['product_id' => $saltena->id, 'name' => 'Salteña histórica', 'units_count' => 19, 'revenue_total' => 19_000],
            ['product_id' => $caprese->id, 'name' => 'Caprese', 'units_count' => 6, 'revenue_total' => 6_000],
            ['product_id' => $humita->id, 'name' => 'Humita', 'units_count' => 5, 'revenue_total' => 5_000],
            ['product_id' => $unitProduct->id, 'name' => 'Bebida histórica', 'units_count' => 2, 'revenue_total' => 2_000],
        ], $report);
    }

    public function test_period_filter_and_non_confirmed_or_deleted_orders_are_excluded(): void
    {
        [$saltena] = $this->products();
        $customer = $this->customer();

        $inRange = $this->order($customer, status: 'waiting', deliveryDate: '2026-08-15');
        $this->directItem($inRange, $saltena, 'Salteña', 'dozen', 1, 12);

        $beforeRange = $this->order($customer, status: 'delivered', deliveryDate: '2026-07-31');
        $this->directItem($beforeRange, $saltena, 'Salteña', 'dozen', 1, 12);

        foreach (['pending_confirmation', 'cancelled'] as $status) {
            $excluded = $this->order($customer, status: $status, deliveryDate: '2026-08-15');
            $this->directItem($excluded, $saltena, 'Salteña', 'unit', 100, 100);
        }

        $deleted = $this->order($customer, status: 'delivered', deliveryDate: '2026-08-15');
        $this->directItem($deleted, $saltena, 'Salteña', 'unit', 100, 100);
        $deleted->delete();

        $report = $this->app->make(BuildProductSalesReport::class)->execute('2026-08-01', '2026-08-31');

        $this->assertSame([
            ['product_id' => $saltena->id, 'name' => 'Salteña', 'units_count' => 12, 'revenue_total' => 12_000],
        ], $report);
    }

    private function customer(): Customer
    {
        return Customer::query()->create(['name' => 'Cliente Contabilidad']);
    }

    /** @return array{Product, Product, Product} */
    private function products(): array
    {
        $category = Category::query()->create([
            'name' => 'Empanadas',
            'slug' => 'accounting-sales-'.$this->sequence,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return [
            $this->product('Salteña actual', 1, $category->id),
            $this->product('Caprese', 2, $category->id),
            $this->product('Humita', 3, $category->id),
        ];
    }

    private function product(string $name, int $sort, ?int $categoryId = null): Product
    {
        $categoryId ??= Category::query()->create([
            'name' => 'Otros',
            'slug' => 'accounting-sales-cat-'.(++$this->sequence),
            'sort_order' => 9,
            'is_active' => true,
        ])->id;

        return Product::query()->create([
            'category_id' => $categoryId,
            'name' => $name,
            'slug' => 'accounting-sales-product-'.(++$this->sequence),
            'unit_price' => 1_000,
            'half_dozen_price' => 5_000,
            'dozen_price' => 9_000,
            'is_available' => true,
            'sort_order' => $sort,
        ]);
    }

    private function order(Customer $customer, string $status, string $deliveryDate): Order
    {
        return Order::query()->forceCreate([
            'public_id' => 'TP-'.(++$this->sequence),
            'customer_id' => $customer->id,
            'customer_name_snapshot' => $customer->name,
            'status' => $status,
            'payment_status' => 'unpaid',
            'condition' => 'raw',
            'delivery_type' => 'pickup',
            'delivery_period' => 'night',
            'delivery_date' => $deliveryDate,
            'items_subtotal' => 0,
            'total' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function directItem(Order $order, Product $product, string $name, string $mode, int $quantity, int $units): void
    {
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $name,
            'pricing_mode' => $mode,
            'quantity' => $quantity,
            'units_count' => $units,
            'unit_price' => $units * 1_000,
            'line_total' => $units * 1_000,
            'regular_price_total' => $units * 1_000,
            'savings' => 0,
        ]);
    }

    /** @param list<array{0: Product, 1: string, 2: int}> $parts */
    private function combinedDozen(Order $order, int $lineTotal, array $parts): void
    {
        $item = $order->items()->create([
            'product_id' => null,
            'product_name' => 'Docena combinada',
            'pricing_mode' => 'combined_dozen',
            'quantity' => 1,
            'units_count' => 12,
            'unit_price' => $lineTotal,
            'line_total' => $lineTotal,
            'regular_price_total' => $lineTotal,
            'savings' => 0,
        ]);

        $item->compositions()->createMany(array_map(
            static fn (array $part): array => [
                'product_id' => $part[0]->id,
                'product_name' => $part[1],
                'quantity' => $part[2],
            ],
            $parts,
        ));
    }
}
