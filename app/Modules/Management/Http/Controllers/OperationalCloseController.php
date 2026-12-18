<?php

namespace App\Modules\Management\Http\Controllers;

use App\Modules\Management\Actions\CreateOperationalClose;
use App\Modules\Management\Actions\ReopenLatestOperationalClose;
use App\Modules\Management\Http\Requests\StoreOperationalCloseRequest;
use App\Modules\Management\Queries\BuildOperationalCloseOverview;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class OperationalCloseController
{
    public function index(BuildOperationalCloseOverview $overview): Response
    {
        return Inertia::render('admin/management/operational-close', [
            'overview' => $overview->execute(),
            'business_today' => CarbonImmutable::today((string) config('orders.timezone'))->toDateString(),
        ]);
    }

    public function store(StoreOperationalCloseRequest $request, CreateOperationalClose $create): RedirectResponse
    {
        $today = CarbonImmutable::today((string) config('orders.timezone'));
        $create->execute(
            CarbonImmutable::parse($request->string('cutoff_date')->toString()),
            (int) $request->user()->getAuthIdentifier(),
            $request->validated('note'),
            $today,
        );

        return back()->with('success', 'Período cerrado.');
    }

    public function reopen(Request $request, ReopenLatestOperationalClose $reopen): RedirectResponse
    {
        $reopen->execute((int) $request->user()->getAuthIdentifier(), CarbonImmutable::now());

        return back()->with('success', 'Período reabierto.');
    }
}
