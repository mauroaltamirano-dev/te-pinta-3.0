<?php

namespace App\Modules\Accounting\Queries;

use App\Modules\Accounting\Support\ResolveAccountingRange;
use App\Modules\Dashboard\Enums\DashboardPeriod;
use App\Modules\Dashboard\Queries\BuildProductSalesReport;
use App\Modules\Dashboard\Queries\BuildSalesEvolution;
use App\Modules\Inventory\Queries\BuildProductCogsReport;
use App\Modules\Management\Queries\BuildManagementFinancialSummary;
use App\Modules\Management\Queries\BuildProductPurchaseReport;

/**
 * Read-only composition behind the Contabilidad page. It gathers, for a selected
 * period, the per-product sales (order snapshots), per-item purchases
 * (purchase_lines), the historical COGS and the derived profit, a sales
 * time-series, and the separation-of-truth totals — each number sourced from the
 * module that owns it, never recomputed here.
 *
 * It writes nothing and owns no new source of truth: it only calls owning-module
 * read models. Profit is a DERIVED ANALYTICAL figure (sales − historical COGS),
 * not formal accounting (see FINANCE.md); ventas (snapshots) and caja/ingresos
 * (ledger) are kept as distinct, separately labelled numbers.
 */
final readonly class BuildAccountingReport
{
    public function __construct(
        private ResolveAccountingRange $range,
        private BuildProductSalesReport $sales,
        private BuildProductPurchaseReport $purchases,
        private BuildProductCogsReport $cogs,
        private BuildSalesEvolution $evolution,
        private BuildManagementFinancialSummary $ledger,
    ) {}

    /** @return array<string, mixed> */
    public function execute(DashboardPeriod $period): array
    {
        [$start, $end] = $this->range->forPeriod($period);
        $startDate = $start->toDateString();
        $endDate = $end->toDateString();

        $sales = $this->sales->execute($startDate, $endDate);
        $purchases = $this->purchases->execute($startDate, $endDate);
        $cogs = $this->cogs->execute($startDate, $endDate);
        $profit = $this->profitByProduct($sales, $cogs);
        $ledger = $this->ledger->execute($startDate, $endDate);

        $productSalesTotal = array_sum(array_column($sales, 'revenue_total'));
        $cogsTotal = array_sum(array_column($cogs, 'cogs_total'));
        $purchasesTotal = array_sum(array_column($purchases, 'total_spend'));

        return [
            'period' => $period->value,
            'range' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'sales' => $sales,
            'purchases' => $purchases,
            'profit' => $profit,
            'evolution' => $this->evolution->execute($period, $start, $end),
            'totals' => [
                // Ventas: product revenue from order snapshots (not ledger money).
                'product_sales_total' => $productSalesTotal,
                // Caja/ingresos: money actually recorded in the Management ledger.
                'ledger_income_total' => $ledger['period_income'],
                'cogs_total' => $cogsTotal,
                // Derived analytical gross profit, not a financial fact.
                'gross_profit_total' => $productSalesTotal - $cogsTotal,
                'purchases_total' => $purchasesTotal,
                'ledger_purchases_total' => $ledger['period_purchases'],
            ],
            'cost_incomplete' => array_any(
                $cogs,
                static fn (array $row): bool => $row['cost_incomplete'],
            ),
        ];
    }

    /**
     * Profit per product = snapshot sales revenue − historical COGS, over the
     * union of products that sold and/or consumed stock in the period.
     *
     * @param  array<int, array{product_id: int, name: string, units_count: int, revenue_total: int}>  $sales
     * @param  array<int, array{product_id: int, name: string, cogs_total: int, cost_incomplete: bool}>  $cogs
     * @return array<int, array{product_id: int, name: string, revenue_total: int, cogs_total: int, profit_total: int, cost_incomplete: bool}>
     */
    private function profitByProduct(array $sales, array $cogs): array
    {
        $revenue = [];
        $names = [];
        foreach ($sales as $row) {
            $revenue[$row['product_id']] = $row['revenue_total'];
            $names[$row['product_id']] = $row['name'];
        }

        $cost = [];
        $incomplete = [];
        foreach ($cogs as $row) {
            $cost[$row['product_id']] = $row['cogs_total'];
            $incomplete[$row['product_id']] = $row['cost_incomplete'];
            $names[$row['product_id']] ??= $row['name'];
        }

        $rows = [];
        foreach ($names as $productId => $name) {
            $productRevenue = $revenue[$productId] ?? 0;
            $productCogs = $cost[$productId] ?? 0;
            $rows[] = [
                'product_id' => $productId,
                'name' => $name,
                'revenue_total' => $productRevenue,
                'cogs_total' => $productCogs,
                'profit_total' => $productRevenue - $productCogs,
                'cost_incomplete' => $incomplete[$productId] ?? false,
            ];
        }

        usort($rows, static fn (array $left, array $right): int => $right['profit_total'] <=> $left['profit_total']
            ?: strcmp($left['name'], $right['name'])
            ?: $left['product_id'] <=> $right['product_id']);

        return $rows;
    }
}
