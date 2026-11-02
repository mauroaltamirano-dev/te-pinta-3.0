<?php

namespace App\Modules\Orders\Http\Controllers;

use App\Modules\Identity\Models\User;
use App\Modules\Orders\Actions\IssueOrderBill;
use App\Modules\Orders\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class OrderBillController
{
    public function __invoke(Request $request, Order $order, IssueOrderBill $issue): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $issue->execute($order, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cuenta enviada a la impresora. Para otra copia, usá "Reimprimir" en la estación.']);

        return back();
    }
}
