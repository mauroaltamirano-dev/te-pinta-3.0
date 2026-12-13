<?php

namespace App\Modules\Printing\Actions;

use App\Modules\Printing\Models\PrintJob;
use Illuminate\Validation\ValidationException;

/**
 * Reprints the most recent kitchen ticket already issued for an order, reusing its frozen payload.
 * It never creates a new document: an order with no kitchen ticket yet has nothing to reprint.
 */
final class ReprintOrderKitchenTicket
{
    public function __construct(private ReprintPrintJob $reprint) {}

    public function execute(int $orderId, int $userId): PrintJob
    {
        $job = PrintJob::queue()
            ->where('order_id', $orderId)
            ->where('kind', 'kitchen_ticket')
            ->latest('id')
            ->first();

        if ($job === null) {
            throw ValidationException::withMessages(['order' => 'Este pedido todavía no tiene comanda para reimprimir.']);
        }

        return $this->reprint->execute($job->id, $userId);
    }
}
