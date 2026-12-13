<?php

namespace Tests\Feature\Printing;

use App\Modules\Customers\Models\Customer;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Orders\Actions\ConfirmTableRound;
use App\Modules\Orders\Actions\CreateOrder;
use App\Modules\Orders\Actions\IssueTableBill;
use App\Modules\Orders\Data\OrderCheckoutData;
use App\Modules\Orders\Enums\DeliveryPeriod;
use App\Modules\Orders\Enums\DeliveryType;
use App\Modules\Orders\Enums\OrderCondition;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\PaymentMethod;
use App\Modules\Orders\Enums\PaymentStatus;
use App\Modules\Orders\Enums\TableRoundKind;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderSetting;
use App\Modules\Orders\Models\TableRound;
use App\Modules\Orders\Support\OrderDocuments;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Products\Enums\PriceTier;
use App\Modules\Products\Models\Category;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\RawPriceDiscount;
use App\Modules\Products\Pricing\EmpanadaUnitPrice;
use App\Modules\Restaurant\Models\DiningArea;
use App\Modules\Restaurant\Models\DiningTable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\OpensPublicOrdering;
use Tests\TestCase;

final class PrintJobTest extends TestCase
{
    use OpensPublicOrdering;
    use RefreshDatabase;

    private Product $salteña;

    private Product $coke;

    private DiningTable $table;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openPublicOrderingAllDay();
        RawPriceDiscount::query()->insert(['pricing_mode' => PriceTier::Dozen->value, 'amount' => 2000]);
        $empanadas = Category::query()->create(['name' => 'Empanadas', 'slug' => 'empanadas', 'sort_order' => 1, 'is_active' => true]);
        $this->salteña = Product::query()->create([
            'category_id' => $empanadas->id, 'name' => 'Salteña', 'slug' => 'saltena', 'pricing_family' => 'empanada',
            'unit_price' => EmpanadaUnitPrice::fromDozen(18000, 10), 'half_dozen_price' => 6 * 1700, 'dozen_price' => 18000,
            'is_available' => true, 'sort_order' => 1,
        ]);
        $this->coke = Product::query()->create([
            'category_id' => $empanadas->id, 'name' => 'Coca-Cola', 'slug' => 'coca-cola', 'pricing_family' => 'unit',
            'unit_price' => 2500, 'half_dozen_price' => 2500, 'dozen_price' => 2500, 'is_available' => true, 'sort_order' => 2,
        ]);
        $area = DiningArea::query()->create(['name' => 'Vereda', 'width' => 1600, 'height' => 1000, 'is_active' => true]);
        $this->table = $area->tables()->create([
            'code' => 'M1', 'shape' => 'rectangle', 'position_x' => '0.1000', 'position_y' => '0.1000',
            'width' => '0.1000', 'height' => '0.1000', 'rotation' => 0, 'is_active' => true,
        ]);
        $this->cashier = User::factory()->withRole(Role::Cashier)->create(['name' => 'Lu']);
        OrderSetting::query()->where('key', 'whatsapp_order_phone')->update(['string_value' => '5491112345678']);
    }

    public function test_each_table_round_stores_one_pending_kitchen_job_and_a_retried_round_stores_none(): void
    {
        $key = (string) Str::uuid();
        $round = $this->round([$this->salteña->id => 6], key: $key);
        $this->round([$this->salteña->id => 6], key: $key);

        $job = PrintJob::query()->sole();
        $this->assertSame(['kitchen_ticket', 'pending', "table-round:{$round->id}", $round->session->order_id], [$job->kind, $job->status, $job->dedupe_key, $job->order_id]);
        $this->assertSame([['name' => 'Salteña', 'quantity' => 6]], $job->payload['lines']);
        $this->assertSame('Mesa M1', $job->payload['title']);
        $this->assertSame($this->cashier->id, $job->requested_by);
    }

    public function test_printing_the_same_bill_twice_stores_one_job_and_a_new_round_stores_a_new_bill(): void
    {
        $session = $this->round([$this->coke->id => 1])->session;
        app(IssueTableBill::class)->execute($session, $this->cashier);
        app(IssueTableBill::class)->execute($session->refresh(), $this->cashier);
        $this->assertSame(1, PrintJob::query()->where('kind', 'bill')->count());

        $this->round([$this->coke->id => 1], session: $session->id);
        app(IssueTableBill::class)->execute($session->refresh(), $this->cashier);
        $this->assertSame([2500, 5000], PrintJob::query()->where('kind', 'bill')->orderBy('id')->get()->map(fn (PrintJob $job): int => $job->payload['total'])->all());
    }

    public function test_admin_and_counter_orders_print_one_kitchen_ticket_with_units_and_no_prices(): void
    {
        $customer = Customer::query()->create(['name' => 'Ana', 'phone' => '+54 9 11 0000-0000', 'phone_normalized' => '5491100000000']);
        $this->actingAs($this->cashier)->post(route('admin.orders.store'), [
            'items' => [['product_id' => $this->salteña->id, 'quantity' => 13], ['product_id' => $this->coke->id, 'quantity' => 2]],
            'addons' => [], 'condition' => 'raw', 'delivery_type' => 'pickup', 'delivery_period' => 'night',
            'delivery_date' => now()->toDateString(), 'delivery_time' => '21:30', 'delivery_address' => null,
            'notes' => 'Retira la hermana', 'customer_id' => $customer->id, 'payment_status' => 'unpaid',
        ])->assertSessionHasNoErrors();
        $order = Order::query()->latest('id')->firstOrFail();

        $job = PrintJob::query()->sole();
        $this->assertSame("order:{$order->id}:kitchen", $job->dedupe_key);
        $this->assertSame('Retiro', $job->payload['title']);
        $this->assertSame('Ana', $job->payload['customer']);
        $this->assertSame('Crudas (para cocinar en casa)', $job->payload['condition']);
        $this->assertSame('Noche 21:30', $job->payload['schedule']);
        $this->assertSame('Retira la hermana', $job->payload['note']);
        $this->assertSame([['name' => 'Salteña', 'quantity' => 13], ['name' => 'Coca-Cola', 'quantity' => 2]], $job->payload['lines']);
        $this->assertStringNotContainsString('18000', json_encode($job->payload, JSON_THROW_ON_ERROR));

        $counter = app(CreateOrder::class)->execute($this->counterData(), OrderSource::Pos, $this->cashier->id);
        $ticket = PrintJob::query()->where('order_id', $counter->id)->sole();
        $this->assertSame('Mostrador', $ticket->payload['title']);
        $this->assertNull($ticket->payload['customer']);
    }

    public function test_an_order_bill_prints_on_demand_with_prices_shipping_contact_and_payment(): void
    {
        $customer = Customer::query()->create(['name' => 'Ana', 'phone' => '+54 9 11 0000-0000', 'phone_normalized' => '5491100000000']);
        $this->actingAs($this->cashier)->post(route('admin.orders.store'), [
            'items' => [['product_id' => $this->salteña->id, 'quantity' => 12], ['product_id' => $this->coke->id, 'quantity' => 2]],
            'addons' => [], 'condition' => 'cooked', 'delivery_type' => 'delivery', 'delivery_period' => 'night',
            'delivery_date' => now()->toDateString(), 'delivery_time' => '21:30', 'delivery_address' => 'Belgrano 123',
            'notes' => 'Tocar timbre', 'customer_id' => $customer->id, 'payment_status' => 'unpaid',
        ])->assertSessionHasNoErrors();
        $order = Order::query()->latest('id')->firstOrFail();
        $this->assertSame(0, PrintJob::query()->where('kind', 'bill')->count());

        $this->actingAs($this->cashier)->post(route('admin.orders.bill', $order))->assertRedirect();
        $this->actingAs($this->cashier)->post(route('admin.orders.bill', $order))->assertRedirect();

        $job = PrintJob::query()->where('kind', 'bill')->sole();
        $this->assertSame("order:{$order->id}:bill:v{$order->edit_version}", $job->dedupe_key);
        $this->assertSame('pending', $job->status);
        $payload = $job->payload;
        $this->assertSame('Delivery', $payload['title']);
        $this->assertSame($order->public_id, $payload['order']);
        $this->assertNull($payload['waiter']);
        $this->assertSame('Ana', $payload['customer']);
        $this->assertSame($order->customer_phone_snapshot, $payload['phone']);
        $this->assertSame('Belgrano 123', $payload['address']);
        $this->assertSame('Noche 21:30', $payload['schedule']);
        $this->assertSame('Tocar timbre', $payload['note']);
        // An unpaid order prints no payment line.
        $this->assertNull($payload['payment']);
        // JSONB stores object keys in its own order, so compare each line by key.
        $this->assertEquals([
            ['name' => 'Salteña', 'detail' => '1 docena', 'quantity' => 12, 'unit_price' => 18000, 'total' => 18000, 'packs' => 1, 'parts' => []],
            ['name' => 'Coca-Cola', 'detail' => null, 'quantity' => 2, 'unit_price' => 2500, 'total' => 5000, 'packs' => 2, 'parts' => []],
        ], $payload['lines']);
        $this->assertSame(23000, $payload['subtotal']);
        $this->assertSame($order->shipping_fee_snapshot, $payload['shipping']);
        $this->assertSame($order->total, $payload['total']);
        $this->assertSame($order->total, $payload['subtotal'] - $payload['discount'] + $payload['shipping'] + $payload['rounding']);
        $this->assertSame(OrderDocuments::BILL_LEGEND, $payload['legend']);
    }

    public function test_a_paid_counter_order_bill_names_the_payment_method_and_has_no_contact(): void
    {
        $order = app(CreateOrder::class)->execute($this->counterData(), OrderSource::Pos, $this->cashier->id);
        $order->forceFill(['payment_status' => PaymentStatus::Paid, 'payment_method' => PaymentMethod::Cash])->save();

        $this->actingAs($this->cashier)->post(route('admin.orders.bill', $order))->assertRedirect();

        $payload = PrintJob::query()->where('kind', 'bill')->sole()->payload;
        $this->assertSame('Mostrador', $payload['title']);
        $this->assertSame('Pagado · Efectivo', $payload['payment']);
        $this->assertNull($payload['customer']);
        $this->assertNull($payload['phone']);
        $this->assertNull($payload['address']);
        $this->assertSame(0, $payload['shipping']);
    }

    public function test_table_and_cancelled_orders_and_members_without_order_management_get_no_order_bill(): void
    {
        $tableOrder = $this->round([$this->coke->id => 1])->session->order;
        $this->actingAs($this->cashier)->post(route('admin.orders.bill', $tableOrder))->assertSessionHasErrors('order');

        $cancelled = app(CreateOrder::class)->execute($this->counterData(), OrderSource::Pos, $this->cashier->id);
        $cancelled->forceFill(['status' => OrderStatus::Cancelled])->save();
        $this->actingAs($this->cashier)->post(route('admin.orders.bill', $cancelled))->assertSessionHasErrors('order');

        $kitchen = User::factory()->withRole(Role::Kitchen)->create();
        $this->actingAs($kitchen)->post(route('admin.orders.bill', $cancelled))->assertForbidden();

        $this->assertSame(0, PrintJob::query()->where('kind', 'bill')->count());
    }

    public function test_a_combined_dozen_prints_its_flavors_as_units_on_the_kitchen_ticket(): void
    {
        $dulce = $this->dulce();
        $customer = Customer::query()->create(['name' => 'Ana', 'phone' => '+54 9 11 0000-0000', 'phone_normalized' => '5491100000000']);
        // Salteña: one dozen plus 1; its last unit joins 11 dulce in a combined dozen.
        $this->actingAs($this->cashier)->post(route('admin.orders.store'), [
            'items' => [['product_id' => $this->salteña->id, 'quantity' => 13], ['product_id' => $this->coke->id, 'quantity' => 2], ['product_id' => $dulce->id, 'quantity' => 11]],
            'addons' => [], 'condition' => 'cooked', 'delivery_type' => 'pickup', 'delivery_period' => 'night',
            'delivery_date' => now()->toDateString(), 'delivery_time' => null, 'delivery_address' => null,
            'notes' => null, 'customer_id' => $customer->id, 'payment_status' => 'unpaid',
        ])->assertSessionHasNoErrors();
        $order = Order::query()->latest('id')->firstOrFail();

        $this->assertSame(['dozen', 'unit', 'combined_dozen'], $order->items()->orderBy('id')->get()->map(fn ($item): string => $item->getRawOriginal('pricing_mode'))->all());
        $this->assertSame([['name' => 'Salteña', 'quantity' => 13], ['name' => 'Coca-Cola', 'quantity' => 2], ['name' => 'Dulce', 'quantity' => 11]], PrintJob::query()->sole()->payload['lines']);
    }

    public function test_a_table_bill_names_a_combined_dozen_and_its_flavors(): void
    {
        $dulce = $this->dulce();
        $session = $this->round([$this->salteña->id => 6])->session;
        $this->round([$dulce->id => 6, $this->coke->id => 1], session: $session->id);

        app(IssueTableBill::class)->execute($session->refresh(), $this->cashier);

        $bill = PrintJob::query()->where('kind', 'bill')->sole()->payload;
        // (6 × 1800 + 6 × 1700) less 20% = 16800; plus 2500. The stored jsonb payload does not keep key order.
        $this->assertEquals([
            ['name' => 'Coca-Cola', 'detail' => null, 'quantity' => 1, 'unit_price' => 2500, 'total' => 2500, 'packs' => 1, 'parts' => []],
            ['name' => 'Docena combinada', 'detail' => '6 Dulce, 6 Salteña', 'quantity' => 12, 'unit_price' => 16800, 'total' => 16800,
                'packs' => 1, 'parts' => [['quantity' => 6, 'name' => 'Dulce'], ['quantity' => 6, 'name' => 'Salteña']]],
        ], $bill['lines']);
        $this->assertSame(19300, $bill['total']);
        $this->assertSame(['Coca-Cola', 'Dulce'], $session->rounds()->where('sequence', 2)->sole()->items()->pluck('name')->all());
    }

    public function test_a_public_order_prints_only_when_staff_first_confirm_it(): void
    {
        $this->postJson(route('public.orders.store'), [
            'items' => [['product_slug' => 'saltena', 'quantity' => 6]], 'addons' => [], 'condition' => 'cooked', 'delivery_type' => 'pickup',
            'delivery_address' => null,
            'notes' => null, 'customer' => ['name' => 'Visitor', 'phone' => '+54 9 11 1234-5678', 'address' => 'X'],
            'idempotency_key' => 'print-public-order-key-0001',
        ])->assertSuccessful();
        $order = Order::query()->latest('id')->firstOrFail();
        $this->assertSame(0, PrintJob::query()->count());

        foreach (['waiting', 'prepared', 'waiting'] as $status) {
            $this->actingAs($this->cashier)->patch(route('admin.orders.status.update', $order), ['status' => $status])->assertSessionHasNoErrors();
        }
        $job = PrintJob::query()->sole();
        $this->assertSame("order:{$order->id}:kitchen", $job->dedupe_key);
        $this->assertSame('Visitor', $job->payload['customer']);
    }

    public function test_confirming_a_public_order_through_the_full_edit_prints_it_once(): void
    {
        $order = $this->publicOrder('print-public-order-key-0003');
        $payload = fn (Order $order): array => [
            'items' => [['product_id' => $this->coke->id, 'quantity' => 2]], 'addons' => [], 'condition' => 'cooked', 'delivery_type' => 'pickup',
            'delivery_period' => 'night', 'delivery_date' => now()->toDateString(), 'delivery_time' => null, 'delivery_address' => null,
            'notes' => null, 'customer_id' => $order->customer_id, 'payment_status' => 'unpaid', 'status' => 'waiting', 'expected_version' => $order->edit_version,
        ];

        $this->actingAs($this->cashier)->put(route('admin.orders.update', $order), $payload($order))->assertSessionHasNoErrors();
        $this->actingAs($this->cashier)->put(route('admin.orders.update', $order), $payload($order->refresh()))->assertSessionHasNoErrors();

        $job = PrintJob::query()->sole();
        $this->assertSame("order:{$order->id}:kitchen", $job->dedupe_key);
        $this->assertSame([['name' => 'Coca-Cola', 'quantity' => 2]], $job->payload['lines']);
    }

    public function test_a_cancelled_public_order_never_prints(): void
    {
        $order = $this->publicOrder('print-public-order-key-0002');

        $this->actingAs($this->cashier)->patch(route('admin.orders.status.update', $order), ['status' => 'cancelled'])->assertSessionHasNoErrors();
        $this->assertSame(0, PrintJob::query()->count());
    }

    public function test_the_station_claims_each_pending_job_once_and_acknowledges_it_idempotently(): void
    {
        $this->round([$this->coke->id => 1]);
        $this->round([$this->coke->id => 1], session: TableRound::query()->value('table_session_id'));

        $claimed = $this->actingAs($this->cashier)->postJson(route('admin.print-jobs.claim'))->assertOk()->json('data');
        $this->assertCount(2, $claimed);
        $this->assertSame(['kitchen_ticket', 'kitchen_ticket'], array_column($claimed, 'kind'));
        $this->assertLessThan($claimed[1]['id'], $claimed[0]['id']);
        $this->assertSame([], $this->postJson(route('admin.print-jobs.claim'))->assertOk()->json('data'));

        $first = $claimed[0];
        $this->postJson(route('admin.print-jobs.printed', $first['id']), ['claim_token' => $first['claim_token']])->assertOk();
        $this->postJson(route('admin.print-jobs.printed', $first['id']), ['claim_token' => $first['claim_token']])->assertOk();
        $this->postJson(route('admin.print-jobs.printed', $claimed[1]['id']), ['claim_token' => (string) Str::uuid()])->assertStatus(409);

        $job = PrintJob::query()->findOrFail($first['id']);
        $this->assertSame(['printed', $this->cashier->id, 1], [$job->status, $job->printed_by, $job->attempts]);
        $this->assertSame('claimed', PrintJob::query()->findOrFail($claimed[1]['id'])->status);
    }

    public function test_a_person_confirms_an_unacknowledged_job_without_its_claim_token(): void
    {
        $this->round([$this->coke->id => 1]);
        $job = $this->actingAs($this->cashier)->postJson(route('admin.print-jobs.claim'))->json('data.0');

        $this->postJson(route('admin.print-jobs.printed', $job['id']))->assertOk()->assertJsonPath('data.status', 'printed');
        $this->postJson(route('admin.print-jobs.printed', $job['id']))->assertOk();
        $this->postJson(route('admin.print-jobs.release', $job['id']))->assertStatus(409);
        $this->assertSame(['printed', $this->cashier->id], [PrintJob::query()->sole()->status, PrintJob::query()->sole()->printed_by]);
    }

    public function test_an_unconfirmed_claim_is_never_printed_again_automatically_and_a_person_releases_it(): void
    {
        $this->round([$this->coke->id => 1]);
        $job = $this->actingAs($this->cashier)->postJson(route('admin.print-jobs.claim'))->json('data.0');
        $this->travel(10)->minutes();

        $this->assertSame([], $this->postJson(route('admin.print-jobs.claim'))->json('data'));
        $status = $this->getJson(route('admin.print-jobs.status'))->assertOk()->json('data');
        $this->assertSame(0, $status['pending']);
        $this->assertSame(1, $status['unconfirmed']);
        $this->assertGreaterThanOrEqual(600, $status['oldest_unconfirmed_seconds']);

        $this->postJson(route('admin.print-jobs.release', $job['id']))->assertOk();
        $this->assertSame('pending', PrintJob::query()->findOrFail($job['id'])->status);
        $this->assertCount(1, $this->postJson(route('admin.print-jobs.claim'))->json('data'));
    }

    public function test_status_reports_pending_jobs_and_the_age_of_the_oldest(): void
    {
        $this->round([$this->coke->id => 1]);
        $this->travel(45)->seconds();

        $status = $this->actingAs($this->cashier)->getJson(route('admin.print-jobs.status'))->assertOk()->json('data');
        $this->assertSame(1, $status['pending']);
        $this->assertGreaterThanOrEqual(45, $status['oldest_pending_seconds']);
    }

    public function test_the_recent_list_includes_every_unconfirmed_job_however_old(): void
    {
        $this->round([$this->coke->id => 1]);
        $old = $this->actingAs($this->cashier)->postJson(route('admin.print-jobs.claim'))->json('data.0.id');
        foreach (range(1, 30) as $round) {
            $this->round([$this->coke->id => 1], session: TableRound::query()->value('table_session_id'));
        }

        $response = $this->getJson(route('admin.print-jobs.index'))->assertOk();
        $this->assertCount(30, $response->json('data'));
        $this->assertNotContains($old, array_column($response->json('data'), 'id'));
        $this->assertSame([$old], array_column($response->json('unconfirmed'), 'id'));
    }

    public function test_the_unconfirmed_list_is_capped_oldest_first_while_status_counts_them_all(): void
    {
        $this->round([$this->coke->id => 1]);
        foreach (range(1, 54) as $round) {
            $this->round([$this->coke->id => 1], session: TableRound::query()->value('table_session_id'));
        }
        $this->actingAs($this->cashier);
        foreach (range(1, 6) as $claim) {
            $this->postJson(route('admin.print-jobs.claim'))->assertOk();
        }

        $unconfirmed = array_column($this->getJson(route('admin.print-jobs.index'))->json('unconfirmed'), 'id');
        $this->assertSame(PrintJob::query()->orderBy('id')->limit(50)->pluck('id')->all(), $unconfirmed);
        $this->assertSame(55, $this->getJson(route('admin.print-jobs.status'))->json('data.unconfirmed'));
    }

    public function test_a_reprint_is_a_new_job_with_the_same_frozen_payload(): void
    {
        $this->round([$this->coke->id => 1]);
        $original = PrintJob::query()->sole();

        $this->actingAs($this->cashier)->postJson(route('admin.print-jobs.reprint', $original->id))->assertCreated();
        $reprint = PrintJob::query()->whereKeyNot($original->id)->sole();
        $this->assertSame([$original->payload, $original->id, 'pending', $original->kind], [$reprint->payload, $reprint->reprint_of_id, $reprint->status, $reprint->kind]);
        $claimed = collect($this->postJson(route('admin.print-jobs.claim'))->json('data'))->keyBy('id');
        $this->assertSame([false, true], [$claimed[$original->id]['reprint'], $claimed[$reprint->id]['reprint']]);
    }

    public function test_a_counter_order_kitchen_ticket_reprints_from_the_order_detail_with_the_same_frozen_payload(): void
    {
        $order = app(CreateOrder::class)->execute($this->counterData(), OrderSource::Pos, $this->cashier->id);
        $original = PrintJob::query()->where('order_id', $order->id)->where('kind', 'kitchen_ticket')->sole();

        $this->actingAs($this->cashier)->post(route('admin.orders.reprint-kitchen', $order))->assertRedirect();

        $reprint = PrintJob::query()->whereKeyNot($original->id)->where('order_id', $order->id)->sole();
        $this->assertSame(
            [$original->payload, $original->id, 'pending', 'kitchen_ticket'],
            [$reprint->payload, $reprint->reprint_of_id, $reprint->status, $reprint->kind],
        );
    }

    public function test_reprinting_a_kitchen_ticket_needs_order_management_and_handles_orders_without_one(): void
    {
        // A pending public order has no kitchen ticket yet: a graceful error, not a crash, and nothing queued.
        $pending = $this->publicOrder('reprint-kitchen-1');
        $this->assertSame(0, PrintJob::query()->where('order_id', $pending->id)->count());
        $this->actingAs($this->cashier)->post(route('admin.orders.reprint-kitchen', $pending))->assertSessionHasErrors('order');
        $this->assertSame(0, PrintJob::query()->count());

        // Without orders.manage the endpoint is forbidden and queues nothing.
        $counter = app(CreateOrder::class)->execute($this->counterData(), OrderSource::Pos, $this->cashier->id);
        $kitchen = User::factory()->withRole(Role::Kitchen)->create();
        $this->actingAs($kitchen)->post(route('admin.orders.reprint-kitchen', $counter))->assertForbidden();
        $this->assertSame(1, PrintJob::query()->where('order_id', $counter->id)->count());
    }

    public function test_print_job_content_cannot_be_rewritten(): void
    {
        $this->round([$this->coke->id => 1]);
        $this->expectException(QueryException::class);
        DB::table('print_jobs')->update(['payload' => '{"lines":[]}']);
    }

    public function test_the_station_never_sees_or_touches_another_restaurants_jobs(): void
    {
        $this->round([$this->coke->id => 1]);
        $own = PrintJob::query()->sole();
        DB::table('restaurants')->insert(['id' => 2, 'name' => 'Otro', 'slug' => 'otro', 'created_at' => now(), 'updated_at' => now()]);
        $foreignId = DB::table('print_jobs')->insertGetId([
            'restaurant_id' => 2, 'kind' => 'kitchen_ticket', 'order_id' => $own->order_id, 'dedupe_key' => 'foreign',
            'payload' => '{"title":"Otro"}', 'requested_by' => $this->cashier->id, 'created_at' => now()->subMinute(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->cashier);
        $this->assertSame(1, $this->getJson(route('admin.print-jobs.status'))->assertOk()->json('data.pending'));
        $this->assertSame([$own->id], array_column($this->getJson(route('admin.print-jobs.index'))->assertOk()->json('data'), 'id'));
        $this->assertSame([$own->id], array_column($this->postJson(route('admin.print-jobs.claim'))->assertOk()->json('data'), 'id'));
        $this->postJson(route('admin.print-jobs.printed', $foreignId))->assertNotFound();
        $this->postJson(route('admin.print-jobs.release', $foreignId))->assertNotFound();
        $this->postJson(route('admin.print-jobs.reprint', $foreignId))->assertNotFound();

        $this->assertSame(['pending', 0], [DB::table('print_jobs')->where('id', $foreignId)->value('status'), DB::table('print_jobs')->where('restaurant_id', 2)->where('id', '<>', $foreignId)->count()]);
        $this->assertSame(2, DB::table('print_jobs')->count());
    }

    public function test_the_print_station_page_opens_for_order_managers_with_the_restaurant_name(): void
    {
        $this->actingAs($this->cashier)->get(route('admin.print-station'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/printing/station')->where('restaurant', 'Te Pinta'));
        $this->actingAs(User::factory()->withRole(Role::Kitchen)->create())->get(route('admin.print-station'))->assertForbidden();
    }

    public function test_members_without_order_management_cannot_operate_the_station(): void
    {
        $this->round([$this->coke->id => 1]);
        $kitchen = User::factory()->withRole(Role::Kitchen)->create();

        $this->actingAs($kitchen)->postJson(route('admin.print-jobs.claim'))->assertForbidden();
        $this->actingAs($kitchen)->getJson(route('admin.print-jobs.status'))->assertForbidden();
        $this->assertSame('pending', PrintJob::query()->sole()->status);
    }

    private function dulce(): Product
    {
        return Product::query()->create([
            'category_id' => $this->salteña->category_id, 'name' => 'Dulce', 'slug' => 'dulce', 'pricing_family' => 'empanada',
            'unit_price' => EmpanadaUnitPrice::fromDozen(20000, 10), 'half_dozen_price' => 6 * 1800, 'dozen_price' => 20000,
            'is_available' => true, 'sort_order' => 3,
        ]);
    }

    /** @param array<int, int> $items */
    private function round(array $items, ?string $key = null, ?int $session = null): TableRound
    {
        return app(ConfirmTableRound::class)->execute(
            diningTableId: $this->table->id, expectedSessionId: $session, kind: TableRoundKind::Order,
            items: array_map(fn (int $id, int $quantity): array => ['product_id' => $id, 'quantity' => $quantity], array_keys($items), $items),
            addons: [], note: null, roundKey: $key ?? (string) Str::uuid(), actor: $this->cashier,
        );
    }

    private function publicOrder(string $idempotencyKey): Order
    {
        return app(CreateOrder::class)->execute(new OrderCheckoutData(
            items: [['product_id' => $this->coke->id, 'quantity' => 1]], addons: [], condition: OrderCondition::Cooked, deliveryType: DeliveryType::Pickup,
            deliveryPeriod: DeliveryPeriod::Night, deliveryDate: now()->toDateString(), deliveryTime: null, deliveryAddress: null, notes: null,
            customerId: null, customerName: 'Visitor', customerPhone: '+54 9 11 1234-5678', customerPhoneNormalized: '5491112345678', customerAddress: null,
            paymentStatus: PaymentStatus::Unpaid, idempotencyKey: $idempotencyKey,
        ), OrderSource::PublicCheckout);
    }

    private function counterData(): OrderCheckoutData
    {
        return new OrderCheckoutData(
            items: [['product_id' => $this->coke->id, 'quantity' => 1]], addons: [], condition: OrderCondition::Cooked, deliveryType: DeliveryType::DineIn,
            deliveryPeriod: null, deliveryDate: null, deliveryTime: null, deliveryAddress: null, notes: null,
            customerId: null, customerName: null, customerPhone: null, customerPhoneNormalized: null, customerAddress: null,
            paymentStatus: PaymentStatus::Unpaid,
        );
    }
}
