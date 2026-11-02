<?php

namespace App\Modules\Orders\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\TableSession;
use App\Modules\Orders\Support\OrderDocuments;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Prints the detailed bill of a delivery, pickup or counter order on demand, from its current snapshot.
 * Table orders print their bill from the table; a cancelled order has nothing to charge.
 */
final readonly class IssueOrderBill
{
    public function __construct(private OrderDocuments $documents) {}

    public function execute(Order $order, User $actor): void
    {
        DB::transaction(function () use ($order, $actor): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (TableSession::query()->where('order_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['order' => 'Este pedido es de una mesa: imprimí la cuenta desde Mesas.']);
            }

            if ($locked->status === OrderStatus::Cancelled) {
                throw ValidationException::withMessages(['order' => 'El pedido está cancelado: no tiene cuenta para imprimir.']);
            }

            event($this->documents->orderBill($locked, $actor));
        });
    }
}
