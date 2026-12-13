<?php

namespace App\Modules\Orders\Http\Controllers;

use App\Modules\Identity\Models\User;
use App\Modules\Orders\Models\Order;
use App\Modules\Printing\Actions\ReprintOrderKitchenTicket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Reprints the order's kitchen ticket (comanda) from the order detail, so staff do not have to
 * open Impresión. It reuses the order's latest frozen kitchen print job; it never re-issues one.
 */
final class OrderKitchenReprintController
{
    public function __invoke(Request $request, Order $order, ReprintOrderKitchenTicket $reprint): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $reprint->execute($order->id, $actor->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Comanda enviada a la impresora. Para otra copia, usá "Reimprimir" en la estación.']);

        return back();
    }
}
