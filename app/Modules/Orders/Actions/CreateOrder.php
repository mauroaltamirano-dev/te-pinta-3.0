<?php

namespace App\Modules\Orders\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Orders\Data\OrderCheckoutData;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\PaymentStatus;
use App\Modules\Orders\Events\OrderPaymentConfirmed;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Pricing\OrderPricingEngine;
use App\Modules\Orders\Support\OrderBusinessDate;
use App\Modules\Orders\Support\OrderDocuments;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final readonly class CreateOrder
{
    public function __construct(
        private OrderPricingEngine $pricing,
        private ResolveOrderCustomer $customers,
        private PersistOrderQuote $quotes,
        private ResolveOrderPayment $payments,
        private OrderBusinessDate $businessDate,
        private OrderDocuments $documents,
    ) {}

    /** @param  bool  $kitchenTicket  false when the caller prints its own ticket (table rounds) */
    public function execute(OrderCheckoutData $data, OrderSource $source, ?int $adminId = null, bool $kitchenTicket = true): Order
    {
        if ($source === OrderSource::Pos) {
            $actor = $adminId === null ? null : User::query()->find($adminId);
            if ($actor === null || ! $actor->canUsePos() || ($data->paymentStatus === PaymentStatus::Paid && ! $actor->canOperateCashier())) {
                throw new AuthorizationException('No tenés permiso para crear este pedido. Pedile acceso a un administrador.');
            }
        }
        $data->assertContext($source);
        $idempotencyHash = $data->idempotencyKey === null ? null : hash_hmac('sha256', $data->idempotencyKey, (string) config('app.key'));
        $fingerprint = $data->idempotencyKey === null ? null : $data->fingerprint();

        if ($idempotencyHash !== null && ($existing = Order::withTrashed()->where('public_checkout_idempotency_hash', $idempotencyHash)->first())) {
            $this->assertSameFingerprint($existing, $fingerprint);

            return $existing->load(['items.compositions', 'toppings']);
        }

        try {
            $order = DB::transaction(function () use ($data, $source, $adminId, $idempotencyHash, $fingerprint, $kitchenTicket): Order {
                $customer = $this->customers->execute($data, $source);
                $quote = $this->pricing->quote(
                    $data->items,
                    $data->condition,
                    $data->addons,
                    $data->deliveryType,
                    $data->discountType,
                    $data->discountValue,
                    $data->assortedDozens,
                    pizzaCombinations: $data->pizzaCombinations,
                );
                $payment = $this->payments->forTotal($quote->total, $data->paymentStatus, $data->paymentMethod);

                $order = Order::query()->create([
                    'customer_id' => $customer?->id,
                    'source' => $source,
                    'customer_name_snapshot' => $data->customerName,
                    'customer_phone_snapshot' => $data->customerPhone,
                    'status' => $source === OrderSource::PublicCheckout || $data->quick ? OrderStatus::PendingConfirmation : OrderStatus::Waiting,
                    'payment_status' => $payment['status'],
                    'payment_method' => $payment['method'],
                    'condition' => $data->condition,
                    'delivery_type' => $data->deliveryType,
                    'delivery_period' => $data->deliveryPeriod,
                    'delivery_date' => $data->deliveryDate,
                    'delivery_time' => $data->deliveryTime,
                    'delivery_address_snapshot' => $data->deliveryType->value === 'delivery' ? $data->deliveryAddress : null,
                    'notes' => $data->notes,
                    'assorted_dozens' => $data->assortedDozens?->toArray(),
                    'pizza_combinations' => $data->pizzaCombinations?->selections ?: null,
                    ...$this->quotes->totals($quote),
                    'public_checkout_idempotency_hash' => $idempotencyHash,
                    'public_checkout_fingerprint' => $fingerprint,
                ]);

                $this->quotes->execute($order, $quote);

                if ($payment['status'] === PaymentStatus::Paid) {
                    if ($adminId === null) {
                        throw new \LogicException('A paid order requires a confirming administrator.');
                    }
                    event(new OrderPaymentConfirmed(
                        orderId: (int) $order->id,
                        amount: (int) $order->total,
                        confirmedOn: $this->businessDate->today(),
                        adminId: $adminId,
                    ));
                }

                // Staff-created orders print on creation (quick ones too, though they await confirmation); public orders print when staff confirm them.
                if ($kitchenTicket && $source !== OrderSource::PublicCheckout && $adminId !== null) {
                    event($this->documents->orderKitchenTicket($order->refresh(), $adminId));
                }

                return $order->refresh()->load(['items.compositions', 'toppings']);
            });
        } catch (QueryException $exception) {
            if ($idempotencyHash === null || $exception->getCode() !== '23505') {
                throw $exception;
            }
            $order = Order::withTrashed()->where('public_checkout_idempotency_hash', $idempotencyHash)->firstOrFail();
            $this->assertSameFingerprint($order, $fingerprint);
            $order->load(['items.compositions', 'toppings']);
        }

        Log::info($source === OrderSource::PublicCheckout ? '[Orders] public_order.created' : '[Orders] order.created', [
            'module' => 'Orders', 'order_id' => $order->public_id,
            'admin_id' => $source === OrderSource::Pos ? null : $adminId,
            'actor_id' => $source === OrderSource::Pos ? $adminId : null,
        ]);

        return $order;
    }

    private function assertSameFingerprint(Order $order, ?string $fingerprint): void
    {
        if ($order->public_checkout_fingerprint !== $fingerprint) {
            throw ValidationException::withMessages(['idempotency_key' => 'Esta clave de idempotencia ya fue usada para otro pedido.']);
        }
    }
}
