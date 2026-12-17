<?php

namespace App\Modules\Accounting\Queries;

use App\Modules\Accounting\Support\ResolveAccountingRange;
use App\Modules\Dashboard\Enums\DashboardPeriod;
use App\Modules\Dashboard\Queries\BuildProductSalesEvolution;
use App\Modules\Inventory\Queries\BuildProductCogsReport;
use App\Modules\Inventory\Queries\ProductInventoryOverview;
use App\Modules\Management\Queries\BuildProductPurchaseReport;

/**
 * Read-only composition behind the per-product Contabilidad drill-down. For one
 * product over a selected period it gathers the sales history (units + revenue
 * bucketed over time, from order snapshots), the purchase history of the items
 * the product consumes (Management `purchase_lines`), and the historical COGS and
 * derived profit (frozen order-consumption cost). Each number stays sourced from
 * the module that owns it — this never reads another module's tables and writes
 * nothing.
 *
 * Purchases are per INVENTORY ITEM, not per product, so the product is mapped to
 * its consumption-component items through the Inventory read-model seam
 * ({@see ProductInventoryOverview}); the `mapping` names exactly which items were
 * considered, so the listing is never presented as more than it is. Profit is a
 * DERIVED ANALYTICAL figure (sales − historical COGS), not formal accounting; the
 * ventas (snapshots) stay distinct from caja/ingresos, which the ledger does not
 * break down per product.
 */
final readonly class BuildProductAccountingReport
{
    public function __construct(
        private ResolveAccountingRange $range,
        private BuildProductSalesEvolution $salesEvolution,
        private BuildProductCogsReport $cogs,
        private BuildProductPurchaseReport $purchases,
        private ProductInventoryOverview $inventory,
    ) {}

    /** @return array<string, mixed> */
    public function execute(int $productId, string $productName, DashboardPeriod $period): array
    {
        [$start, $end] = $this->range->forPeriod($period);
        $startDate = $start->toDateString();
        $endDate = $end->toDateString();

        $evolution = $this->salesEvolution->execute($productId, $period, $start, $end);
        $unitsTotal = array_sum(array_column($evolution, 'units_count'));
        $revenueTotal = array_sum(array_column($evolution, 'revenue_total'));

        // Map the product to the items it consumes; those are the purchasable inputs.
        $components = $this->inventory->execute($productId)['consumption']['components'];
        $mapping = array_map(
            static fn (array $component): array => [
                'item_id' => (int) $component['item_id'],
                'item_name' => (string) $component['item_name'],
            ],
            $components,
        );
        $itemIds = array_column($mapping, 'item_id');
        $purchases = $this->purchases->execute($startDate, $endDate, $itemIds);

        $cogsRow = $this->cogs->execute($startDate, $endDate, $productId)[0] ?? null;
        $cogsTotal = $cogsRow['cogs_total'] ?? 0;

        return [
            'product' => ['id' => $productId, 'name' => $productName],
            'period' => $period->value,
            'range' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            // Ventas: units and revenue from order snapshots (not ledger money).
            'sales' => [
                'units_count' => (int) $unitsTotal,
                'revenue_total' => (int) $revenueTotal,
                'evolution' => $evolution,
            ],
            'purchases' => [
                'mapping' => $mapping,
                'items' => $purchases,
                'total_spend' => array_sum(array_column($purchases, 'total_spend')),
            ],
            'cost' => [
                // Historical COGS actually transferred at delivery, not a financial fact.
                'cogs_total' => (int) $cogsTotal,
                'cost_incomplete' => (bool) ($cogsRow['cost_incomplete'] ?? false),
                // Derived analytical profit = ventas (snapshots) − historical COGS.
                'profit_total' => (int) $revenueTotal - (int) $cogsTotal,
            ],
        ];
    }
}
