<?php

namespace Tests\Feature\Accounting;

use App\Modules\Customers\Models\Customer;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Orders\Models\Order;
use App\Modules\Products\Models\Category;
use App\Modules\Products\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class AccountingPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-08-19 15:00:00 UTC'));
    }

    public function test_requires_finance_view_permission(): void
    {
        $this->get(route('admin.accounting.index'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->withRole(Role::Kitchen)->create())
            ->get(route('admin.accounting.index'))
            ->assertForbidden();
    }

    public function test_accountant_sees_the_report_with_sales_and_separated_totals(): void
    {
        $category = Category::query()->create(['name' => 'Empanadas', 'slug' => 'acc-page']);
        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Salteña',
            'slug' => 'acc-page-saltena',
            'unit_price' => 1_000,
            'half_dozen_price' => 5_000,
            'dozen_price' => 9_000,
            'is_available' => true,
            'sort_order' => 1,
        ]);
        $customer = Customer::query()->create(['name' => 'Cliente']);

        $order = Order::query()->forceCreate([
            'public_id' => 'TP-800001',
            'customer_id' => $customer->id,
            'customer_name_snapshot' => $customer->name,
            'status' => 'delivered',
            'payment_status' => 'unpaid',
            'condition' => 'raw',
            'delivery_type' => 'pickup',
            'delivery_period' => 'night',
            'delivery_date' => '2026-08-10',
            'items_subtotal' => 9_000,
            'total' => 9_000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => 'Salteña',
            'pricing_mode' => 'dozen',
            'quantity' => 1,
            'units_count' => 12,
            'unit_price' => 9_000,
            'line_total' => 9_000,
            'regular_price_total' => 9_000,
            'savings' => 0,
        ]);

        $this->actingAs(User::factory()->withRole(Role::Accountant)->create())
            ->get(route('admin.accounting.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/accounting')
                ->where('report.period', 'since_close')
                ->where('report.range.start_date', '2026-08-10')
                ->where('report.range.end_date', '2026-08-10')
                ->where('report.sales', [
                    ['product_id' => $product->id, 'name' => 'Salteña', 'units_count' => 12, 'revenue_total' => 9_000],
                ])
                ->where('report.totals.product_sales_total', 9_000)
                ->where('report.totals.ledger_income_total', 0)
                ->where('report.totals.gross_profit_total', 9_000)
                ->where('report.purchases', [])
                ->has('report.evolution')
                ->where('report.cost_incomplete', false));
    }

    public function test_period_filter_is_validated(): void
    {
        $this->actingAs(User::factory()->withRole(Role::Accountant)->create())
            ->get(route('admin.accounting.index', ['period' => 'rolling']))
            ->assertSessionHasErrors('period');
    }
}
