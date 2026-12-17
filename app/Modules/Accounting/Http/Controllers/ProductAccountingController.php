<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Queries\BuildProductAccountingReport;
use App\Modules\Dashboard\Enums\DashboardPeriod;
use App\Modules\Products\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Per-product Contabilidad drill-down. It binds the product as the drill-down
 * subject (identity only) and composes all numbers through the read-only
 * {@see BuildProductAccountingReport} seam; Accounting never reads another
 * module's tables and writes nothing.
 */
final class ProductAccountingController
{
    public function __invoke(Request $request, Product $product, BuildProductAccountingReport $report): Response
    {
        $filters = $request->validate([
            'period' => ['nullable', Rule::enum(DashboardPeriod::class)],
        ]);
        $period = DashboardPeriod::from($filters['period'] ?? DashboardPeriod::SinceClose->value);

        return Inertia::render('admin/accounting/product', [
            'report' => fn (): array => $report->execute($product->id, $product->name, $period),
        ]);
    }
}
