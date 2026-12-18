<?php

namespace Tests\Feature\Accounting;

use App\Modules\Customers\Models\Customer;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Management\Actions\CreateOperationalClose;
use App\Modules\Management\Actions\ReopenLatestOperationalClose;
use App\Modules\Orders\Models\Order;
use App\Modules\Products\Models\Category;
use App\Modules\Products\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The operational close only moves the DEFAULT ("desde el último cierre") reporting boundary of
 * the Contabilidad report; it never rewrites history and explicit periods ignore it. Asserted
 * through the Accounting controller + read model, not internal storage.
 */
final class OperationalCloseRangeTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-08-19 15:00:00 UTC'));
        $category = Category::query()->create(['name' => 'Empanadas', 'slug' => 'close-range']);
        $this->product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Salteña',
            'slug' => 'close-range-saltena',
            'unit_price' => 1_000,
            'half_dozen_price' => 5_000,
            'dozen_price' => 9_000,
            'is_available' => true,
            'sort_order' => 1,
        ]);
    }

    private function sale(string $deliveryDate, int $revenue): void
    {
        $this->sequence++;
        $customer = Customer::query()->create(['name' => 'Cliente '.$this->sequence]);
        $order = Order::query()->forceCreate([
            'public_id' => sprintf('TP-90%04d', $this->sequence),
            'customer_id' => $customer->id,
            'customer_name_snapshot' => $customer->name,
            'status' => 'delivered',
            'payment_status' => 'unpaid',
            'condition' => 'raw',
            'delivery_type' => 'pickup',
            'delivery_period' => 'night',
            'delivery_date' => $deliveryDate,
            'items_subtotal' => $revenue,
            'total' => $revenue,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $order->items()->create([
            'product_id' => $this->product->id,
            'product_name' => 'Salteña',
            'pricing_mode' => 'dozen',
            'quantity' => 1,
            'units_count' => 12,
            'unit_price' => $revenue,
            'line_total' => $revenue,
            'regular_price_total' => $revenue,
            'savings' => 0,
        ]);
    }

    private function close(string $cutoff): void
    {
        app(CreateOperationalClose::class)->execute(
            CarbonImmutable::parse($cutoff),
            User::factory()->administrator()->create()->id,
            null,
            CarbonImmutable::parse('2026-08-19'),
        );
    }

    /** @return array<string, mixed> */
    private function report(array $query = []): array
    {
        $response = $this->actingAs(User::factory()->withRole(Role::Accountant)->create())
            ->get(route('admin.accounting.index', $query))
            ->assertOk();

        $data = [];
        $response->assertInertia(function (Assert $page) use (&$data): void {
            $data = $page->toArray()['props']['report'];
        });

        return $data;
    }

    public function test_default_period_starts_at_the_active_cutoff(): void
    {
        $this->sale('2026-08-05', 7_000); // before the cut
        $this->sale('2026-08-10', 11_000); // on the cut (inclusive)
        $this->sale('2026-08-15', 13_000); // after the cut
        $this->close('2026-08-10');

        $report = $this->report();

        $this->assertSame('since_close', $report['period']);
        $this->assertSame('2026-08-10', $report['range']['start_date']);
        $this->assertSame('2026-08-19', $report['range']['end_date']);
        // Only the sales on or after the cutoff count in the open period.
        $this->assertSame(24_000, $report['totals']['product_sales_total']);
    }

    public function test_without_a_close_the_default_matches_all_time(): void
    {
        $this->sale('2026-08-05', 7_000);
        $this->sale('2026-08-15', 13_000);

        $default = $this->report();
        $allTime = $this->report(['period' => 'all']);

        // Differential: with no close the since_close default is exactly the pre-slice all-time view.
        $this->assertSame('since_close', $default['period']);
        $this->assertSame($allTime['range']['start_date'], $default['range']['start_date']);
        $this->assertSame($allTime['range']['end_date'], $default['range']['end_date']);
        $this->assertSame(20_000, $default['totals']['product_sales_total']);
        $this->assertSame($allTime['totals']['product_sales_total'], $default['totals']['product_sales_total']);
    }

    public function test_an_explicit_period_ignores_the_close(): void
    {
        $this->sale('2026-08-05', 7_000);
        $this->sale('2026-08-15', 13_000);
        $this->close('2026-08-10');

        $report = $this->report(['period' => 'month']);

        $this->assertSame('month', $report['period']);
        $this->assertSame('2026-08-01', $report['range']['start_date']);
        $this->assertSame('2026-08-31', $report['range']['end_date']);
        // The whole calendar month, cutoff ignored.
        $this->assertSame(20_000, $report['totals']['product_sales_total']);
    }

    public function test_reopening_restores_the_previous_boundary(): void
    {
        $this->sale('2026-08-05', 7_000);
        $this->sale('2026-08-10', 11_000);
        $this->sale('2026-08-15', 13_000);
        $this->close('2026-08-08');
        $this->close('2026-08-12');

        // Active cut at 2026-08-12: only the 08-15 sale.
        $this->assertSame(13_000, $this->report()['totals']['product_sales_total']);

        app(ReopenLatestOperationalClose::class)->execute(
            User::factory()->administrator()->create()->id,
            CarbonImmutable::now(),
        );

        // Boundary falls back to 2026-08-08: the 08-10 and 08-15 sales.
        $this->assertSame(24_000, $this->report()['totals']['product_sales_total']);
    }
}
