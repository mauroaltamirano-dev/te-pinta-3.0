<?php

namespace App\Modules\Orders\Support;

use App\Modules\Identity\Models\User;
use App\Modules\Orders\Enums\DeliveryType;
use App\Modules\Orders\Enums\OrderCondition;
use App\Modules\Orders\Enums\PaymentStatus;
use App\Modules\Orders\Enums\PricingMode;
use App\Modules\Orders\Enums\TableRoundKind;
use App\Modules\Orders\Events\PrintableDocumentIssued;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Orders\Models\TableRound;
use App\Modules\Orders\Models\TableSession;
use App\Modules\Restaurant\Queries\ServiceTables;

/** Builds the frozen print payloads: kitchen tickets have no prices, bills do. */
final readonly class OrderDocuments
{
    public const BILL_LEGEND = 'Documento no válido como factura';

    private const PERIODS = ['midday' => 'Mediodía', 'afternoon' => 'Tarde', 'night' => 'Noche'];

    private const PAYMENT_METHODS = ['cash' => 'Efectivo', 'bank_transfer' => 'Transferencia', 'debit_card' => 'Débito'];

    public function __construct(private OrderBusinessDate $businessDate, private ServiceTables $tables) {}

    public function kitchenTicket(TableSession $session, TableRound $round, User $actor): PrintableDocumentIssued
    {
        $now = $this->businessDate->today();
        $waiter = $session->waiter;

        return new PrintableDocumentIssued('kitchen_ticket', "table-round:{$round->id}", $session->order_id, [
            'title' => $this->title($session),
            'order' => $session->order->public_id,
            'round' => $round->sequence,
            'void' => $round->kind === TableRoundKind::Void,
            'date' => $now->toDateString(),
            'time' => $now->format('H:i'),
            'waiter' => $waiter->name,
            'added_by' => $actor->id === $waiter->id ? null : $round->confirmed_by_role->label().' '.$actor->name,
            'note' => $round->note,
            'lines' => $this->tableKitchenLines($round),
        ], $actor->id);
    }

    /** @return list<array{name: string, quantity: int}> */
    private function tableKitchenLines(TableRound $round): array
    {
        /** @var array<array-key, array{name: string, quantity: int}> $lines */
        $lines = [];
        foreach ($round->items as $item) {
            $key = $item->product_id === null ? 'addon'.$item->order_addon_id : 'product'.$item->product_id;
            $lines[$key] = ['name' => $item->name, 'quantity' => $item->quantity];
        }
        foreach ($round->pizza_combinations ?? [] as $pair) {
            $left = 'product'.$pair['first_product_id'];
            $right = 'product'.$pair['second_product_id'];
            $leftLine = $lines[$left] ?? null;
            $rightLine = $lines[$right] ?? null;
            if ($leftLine === null || $rightLine === null) {
                throw new \LogicException('A paired pizza is missing its half products in the saved round.');
            }
            $count = $pair['quantity'];
            $lines[] = ['name' => 'Pizza combinada: '.$leftLine['name'].' + '.$rightLine['name'], 'quantity' => $count];
            $lines[$left] = ['name' => $leftLine['name'], 'quantity' => $leftLine['quantity'] - $count];
            $lines[$right] = ['name' => $rightLine['name'], 'quantity' => $rightLine['quantity'] - $count];
        }

        return array_values(array_filter($lines, fn (array $line): bool => $line['quantity'] > 0));
    }

    /**
     * The kitchen ticket of a whole order outside table service (admin, counter, confirmed public order):
     * units per product, never prices. One per order (dedupe key), however often its status changes.
     */
    public function orderKitchenTicket(Order $order, int $actorId): PrintableDocumentIssued
    {
        $now = $this->businessDate->today();
        $units = [];
        foreach ($order->items()->with('compositions')->orderBy('id')->get() as $item) {
            if ($item->getRawOriginal('pricing_mode') === PricingMode::CombinedPizza->value) {
                $flavors = $item->compositions->pluck('product_name')->implode(' + ');
                $units['pizza'.$item->id] = ['name' => 'Pizza combinada: '.$flavors, 'quantity' => $item->quantity];

                continue;
            }
            // The kitchen counts flavors: a combined dozen adds each of its parts to that flavor's units.
            $parts = $item->compositions->isNotEmpty()
                ? $item->compositions->sortBy('id')->map(fn ($part): array => [$part->product_id, $part->product_name, $part->quantity])->all()
                : [[$item->product_id, $item->product_name, $item->units_count]];
            foreach ($parts as [$productId, $name, $quantity]) {
                $key = $productId === null ? 'n'.$name : 'p'.$productId;
                $units[$key] ??= ['name' => $name, 'quantity' => 0];
                $units[$key]['quantity'] += $quantity;
            }
        }
        $addons = $order->toppings()->orderBy('id')->get()->map(fn ($topping): array => ['name' => $topping->name, 'quantity' => $topping->quantity]);

        return new PrintableDocumentIssued('kitchen_ticket', "order:{$order->id}:kitchen", $order->id, [
            'title' => $this->orderTitle($order),
            'order' => $order->public_id,
            'round' => null,
            'void' => false,
            'date' => $now->toDateString(),
            'time' => $now->format('H:i'),
            'waiter' => null,
            'added_by' => null,
            'customer' => $order->customer_name_snapshot,
            'condition' => $order->condition === OrderCondition::Raw ? 'Crudas (para cocinar en casa)' : null,
            'schedule' => $this->schedule($order),
            'delivery_date' => $order->delivery_date?->toDateString(),
            'note' => $order->notes,
            'lines' => [...array_values($units), ...$addons->all()],
        ], $actorId);
    }

    public function bill(TableSession $session, Order $order, User $actor): PrintableDocumentIssued
    {
        $now = $this->businessDate->today();

        return new PrintableDocumentIssued('bill', $this->billKey($order), $order->id, [
            'title' => $this->title($session),
            'order' => $order->public_id,
            'date' => $now->toDateString(),
            'time' => $now->format('H:i'),
            'waiter' => $session->waiter->name,
            ...$this->billAmounts($order),
            'legend' => self::BILL_LEGEND,
        ], $actor->id);
    }

    /**
     * The detailed bill of an order outside table service (delivery, pickup, counter), printed on demand.
     * Besides prices it carries what the delivery person needs: contact, address, schedule and whether to charge.
     */
    public function orderBill(Order $order, User $actor): PrintableDocumentIssued
    {
        $now = $this->businessDate->today();
        $delivery = $order->delivery_type === DeliveryType::Delivery;

        return new PrintableDocumentIssued('bill', $this->billKey($order), $order->id, [
            'title' => $this->orderTitle($order),
            'order' => $order->public_id,
            'date' => $now->toDateString(),
            'time' => $now->format('H:i'),
            'waiter' => null,
            'customer' => $order->customer_name_snapshot,
            'phone' => $delivery ? $order->customer_phone_snapshot : null,
            'address' => $delivery ? $order->delivery_address_snapshot : null,
            'schedule' => $this->schedule($order),
            'delivery_date' => $order->delivery_date?->toDateString(),
            'note' => $order->notes,
            'payment' => match ($order->payment_status) {
                PaymentStatus::Unpaid => null,
                PaymentStatus::Paid => trim('Pagado'.($order->payment_method === null ? '' : ' · '.self::PAYMENT_METHODS[$order->payment_method->value])),
                PaymentStatus::NotRequired => 'No requiere pago',
            },
            ...$this->billAmounts($order),
            'legend' => self::BILL_LEGEND,
        ], $actor->id);
    }

    /** One bill per order version: printing again unchanged reuses the job; an edit yields a new bill. */
    private function billKey(Order $order): string
    {
        return "order:{$order->id}:bill:v{$order->edit_version}";
    }

    /** @return array{lines: list<array<string, mixed>>, subtotal: int, discount: int, shipping: int, rounding: int, total: int} */
    private function billAmounts(Order $order): array
    {
        $lines = $order->items()->with('compositions')->orderBy('id')->get()->map(fn (OrderItem $item): array => [
            'name' => $item->product_name,
            // Customers count units; a dozen line is priced per dozen, so its detail names the packs.
            'detail' => $this->packs($item),
            'quantity' => $item->units_count,
            'unit_price' => $item->unit_price,
            'total' => $item->line_total,
            // A combined dozen prints its packs on one line and each flavor below it.
            'packs' => $item->quantity,
            'parts' => $item->compositions->sortBy('id')->map(fn ($part): array => ['quantity' => $part->quantity, 'name' => $part->product_name])->values()->all(),
        ]);
        $addons = $order->toppings()->orderBy('id')->get()->map(fn ($topping): array => [
            'name' => $topping->name, 'detail' => null, 'quantity' => $topping->quantity, 'unit_price' => $topping->unit_price, 'total' => $topping->subtotal,
            'packs' => $topping->quantity, 'parts' => [],
        ]);
        $subtotal = (int) $order->items_subtotal + (int) $order->toppings_subtotal;
        $discount = (int) $order->discount_amount;
        $shipping = (int) $order->shipping_fee_snapshot;

        return [
            'lines' => [...$lines->all(), ...$addons->all()],
            'subtotal' => $subtotal,
            'discount' => $discount,
            'shipping' => $shipping,
            'rounding' => (int) $order->total - ($subtotal - $discount + $shipping),
            'total' => (int) $order->total,
        ];
    }

    private function orderTitle(Order $order): string
    {
        return match ($order->delivery_type) {
            DeliveryType::Delivery => 'Delivery',
            DeliveryType::Pickup => 'Retiro',
            DeliveryType::DineIn => 'Mostrador',
        };
    }

    private function schedule(Order $order): ?string
    {
        $period = $order->delivery_period === null ? null : self::PERIODS[$order->delivery_period->value];

        return $period === null ? null : trim($period.' '.substr((string) $order->delivery_time, 0, 5));
    }

    private function packs(OrderItem $item): ?string
    {
        $count = $item->quantity;
        if ($item->compositions->isNotEmpty()) {
            // A combined dozen lists its flavors, most expensive first as they were filled.
            return $item->compositions->sortBy('id')->map(fn ($part): string => "{$part->quantity} {$part->product_name}")->implode(', ');
        }

        return match ($item->getRawOriginal('pricing_mode')) {
            PricingMode::Dozen->value, PricingMode::CombinedDozen->value => $count === 1 ? '1 docena' : "{$count} docenas",
            PricingMode::HalfDozen->value => $count === 1 ? '1 media docena' : "{$count} medias docenas",
            default => null,
        };
    }

    private function title(TableSession $session): string
    {
        return 'Mesa '.$this->tables->code($session->dining_table_id);
    }
}
