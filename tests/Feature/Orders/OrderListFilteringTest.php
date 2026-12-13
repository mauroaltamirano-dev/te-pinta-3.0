<?php

namespace Tests\Feature\Orders;

use App\Modules\Customers\Models\Customer;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\TableSession;
use App\Modules\Restaurant\Models\DiningArea;
use App\Modules\Restaurant\Models\DiningTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class OrderListFilteringTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $waiter;

    private Customer $customer;

    private DiningTable $table;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->administrator()->create();
        $this->waiter = User::factory()->withRole(Role::Waiter)->create(['name' => 'Franco']);
        $this->customer = Customer::query()->create(['name' => 'Cliente']);
        $area = DiningArea::query()->create(['name' => 'Vereda', 'width' => 1600, 'height' => 1000, 'is_active' => true]);
        $this->table = $area->tables()->create([
            'code' => 'M1', 'shape' => 'rectangle', 'position_x' => '0.1000', 'position_y' => '0.1000',
            'width' => '0.1000', 'height' => '0.1000', 'rotation' => 0, 'is_active' => true,
        ]);
    }

    public function test_default_order_ranks_recent_activity_first_regardless_of_delivery_type(): void
    {
        // Old table order (dine_in, null delivery_date) created days ago.
        $oldTable = $this->tableOrder('TP-910001', '2026-08-10 09:00:00');
        // Fresh client delivery order (dated) created now, after the old table.
        $freshDelivery = $this->scheduledOrder('TP-910002', 'delivery', '2026-08-16', '2026-08-13 20:00:00');

        // Including both kinds, the recent activity must rank above the old table,
        // never below it because the table has a null delivery_date.
        $this->actingAs($this->admin)
            ->get(route('admin.orders.index', ['types' => ['delivery', 'table']]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('orders.total', 2)
                ->where('orders.data.0.id', $freshDelivery->public_id)
                ->where('orders.data.1.id', $oldTable->public_id));

        // Within the default (non-table) view, a fresh counter order ranks above an
        // older dated pickup order.
        $oldPickup = $this->scheduledOrder('TP-910003', 'pickup', '2026-08-16', '2026-08-11 10:00:00');
        $freshCounter = $this->counterOrder('TP-910004', '2026-08-14 12:00:00');

        $this->actingAs($this->admin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('orders.data.0.id', $freshCounter->public_id));
    }

    public function test_user_selectable_sorts_still_work(): void
    {
        $early = $this->scheduledOrder('TP-910010', 'pickup', '2026-08-10', '2026-08-01 10:00:00');
        $late = $this->scheduledOrder('TP-910011', 'pickup', '2026-08-20', '2026-08-02 10:00:00');

        $this->actingAs($this->admin)
            ->get(route('admin.orders.index', ['sort' => 'delivery_date', 'direction' => 'desc']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.sort', 'delivery_date')
                ->where('orders.data.0.id', $late->public_id)
                ->where('orders.data.1.id', $early->public_id));
    }

    public function test_delivery_type_filter_returns_only_requested_kinds(): void
    {
        $counter = $this->counterOrder('TP-910020', '2026-08-10 12:00:00');
        $pickup = $this->scheduledOrder('TP-910021', 'pickup', '2026-08-16', '2026-08-10 12:00:00');
        $delivery = $this->scheduledOrder('TP-910022', 'delivery', '2026-08-16', '2026-08-10 12:00:00');
        $table = $this->tableOrder('TP-910023', '2026-08-10 12:00:00');

        // Default view shows counter/pickup/delivery and excludes table orders.
        $this->actingAs($this->admin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.types', ['counter', 'pickup', 'delivery'])
                ->where('orders.total', 3)
                ->where('orders.data', function (Collection $rows) use ($counter, $pickup, $delivery): bool {
                    $ids = array_map(fn (array $row): string => $row['id'], $rows->all());
                    sort($ids);
                    $expected = [$counter->public_id, $pickup->public_id, $delivery->public_id];
                    sort($expected);

                    return $ids === $expected;
                }));

        $this->actingAs($this->admin)
            ->get(route('admin.orders.index', ['types' => ['table']]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('orders.total', 1)
                ->where('orders.data.0.id', $table->public_id));

        $this->actingAs($this->admin)
            ->get(route('admin.orders.index', ['types' => ['counter']]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('orders.total', 1)
                ->where('orders.data.0.id', $counter->public_id));

        $this->actingAs($this->admin)
            ->get(route('admin.orders.index', ['types' => ['pickup']]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('orders.total', 1)
                ->where('orders.data.0.id', $pickup->public_id));

        $this->actingAs($this->admin)
            ->get(route('admin.orders.index', ['types' => ['delivery']]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('orders.total', 1)
                ->where('orders.data.0.id', $delivery->public_id));
    }

    public function test_delivery_type_filter_combines_with_status_group_and_search(): void
    {
        $this->customer->update(['name' => 'Ana']);
        $waitingPickup = $this->scheduledOrder('TP-910030', 'pickup', '2026-08-16', '2026-08-10 12:00:00');
        $deliveredPickup = $this->scheduledOrder('TP-910031', 'pickup', '2026-08-16', '2026-08-10 12:00:00');
        $deliveredPickup->update(['status' => 'delivered']);
        $this->scheduledOrder('TP-910032', 'delivery', '2026-08-16', '2026-08-10 12:00:00');
        $other = Customer::query()->create(['name' => 'Beto']);
        $this->scheduledOrder('TP-910033', 'pickup', '2026-08-16', '2026-08-10 12:00:00', $other);

        $this->actingAs($this->admin)
            ->get(route('admin.orders.index', [
                'types' => ['pickup'],
                'group' => 'in_progress',
                'search' => 'Ana',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('orders.total', 1)
                ->where('orders.data.0.id', $waitingPickup->public_id));
    }

    private function scheduledOrder(string $publicId, string $deliveryType, string $date, string $createdAt, ?Customer $customer = null): Order
    {
        $customer ??= $this->customer;

        return Order::query()->forceCreate([
            'public_id' => $publicId,
            'source' => 'admin',
            'customer_id' => $customer->id,
            'customer_name_snapshot' => $customer->name,
            'status' => 'waiting',
            'payment_status' => 'unpaid',
            'condition' => 'cooked',
            'delivery_type' => $deliveryType,
            'delivery_period' => 'night',
            'delivery_date' => $date,
            'delivery_address_snapshot' => $deliveryType === 'delivery' ? 'Calle Falsa 123' : null,
            'items_subtotal' => 16000,
            'toppings_subtotal' => 0,
            'shipping_fee_snapshot' => 0,
            'combined_dozen_savings' => 0,
            'discount_amount' => 0,
            'total' => 16000,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function counterOrder(string $publicId, string $createdAt): Order
    {
        return Order::query()->forceCreate([
            'public_id' => $publicId,
            'source' => 'pos',
            'customer_id' => null,
            'customer_name_snapshot' => null,
            'status' => 'waiting',
            'payment_status' => 'unpaid',
            'condition' => 'cooked',
            'delivery_type' => 'dine_in',
            'delivery_period' => null,
            'delivery_date' => null,
            'items_subtotal' => 16000,
            'toppings_subtotal' => 0,
            'shipping_fee_snapshot' => 0,
            'combined_dozen_savings' => 0,
            'discount_amount' => 0,
            'total' => 16000,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function tableOrder(string $publicId, string $createdAt): Order
    {
        $order = $this->counterOrder($publicId, $createdAt);
        TableSession::query()->create([
            'dining_table_id' => $this->table->id,
            'order_id' => $order->id,
            'waiter_id' => $this->waiter->id,
            'opened_at' => $createdAt,
        ]);

        return $order;
    }
}
