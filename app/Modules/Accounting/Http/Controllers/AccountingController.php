<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Queries\BuildAccountingReport;
use App\Modules\Dashboard\Enums\DashboardPeriod;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class AccountingController
{
    public function __invoke(Request $request, BuildAccountingReport $report): Response
    {
        $filters = $request->validate([
            'period' => ['nullable', Rule::enum(DashboardPeriod::class)],
        ]);
        $period = DashboardPeriod::from($filters['period'] ?? DashboardPeriod::SinceClose->value);

        return Inertia::render('admin/accounting', [
            'report' => fn (): array => $report->execute($period),
        ]);
    }
}
