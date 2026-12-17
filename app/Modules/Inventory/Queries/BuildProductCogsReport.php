<?php

namespace App\Modules\Inventory\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Historical cost of goods sold per product over a period, read from the frozen
 * order-consumption snapshots recorded when an order was delivered
 * (`order_inventory_consumption_components.allocated_cost`, dated by the
 * consumption's `effective_date`). Consumptions that were later reversed
 * (delivery cancelled) are excluded, so the figure is the net COGS still
 * standing.
 *
 * This is the historical COGS actually transferred at delivery — not the
 * "today" costing estimate of {@see BuildProductUnitEconomics}. Per FINANCE.md,
 * historical COGS is an analytical figure, not a financial fact. A product with
 * any component of unknown cost is flagged `cost_incomplete`, so a profit report
 * never presents a partial COGS as the whole truth. Read-only.
 */
final readonly class BuildProductCogsReport
{
    /**
     * Ordered by COGS desc, then name, then product id. Pass `$productId` to scope
     * the report to a single product (the per-product drill-down); `null` covers
     * every product that consumed stock in the period.
     *
     * @return array<int, array{product_id: int, name: string, cogs_total: int, cost_incomplete: bool}>
     */
    public function execute(?string $startDate = null, ?string $endDate = null, ?int $productId = null): array
    {
        $components = DB::table('order_inventory_consumption_components AS components')
            ->join('order_inventory_consumptions AS consumptions', 'consumptions.id', '=', 'components.order_inventory_consumption_id')
            ->whereNotExists(fn (Builder $query) => $query
                ->from('order_inventory_consumption_reversals AS reversals')
                ->whereColumn('reversals.order_inventory_consumption_id', 'consumptions.id'))
            ->when($startDate !== null && $endDate !== null, fn (Builder $query) => $query
                ->whereBetween('consumptions.effective_date', [$startDate, $endDate]))
            ->when($productId !== null, fn (Builder $query) => $query
                ->where('components.product_id', $productId))
            ->selectRaw('components.product_id, components.product_name_snapshot, components.allocated_cost, consumptions.effective_date, components.id');

        $ranked = DB::query()
            ->fromSub($components, 'components')
            ->selectRaw('product_id, product_name_snapshot, allocated_cost, ROW_NUMBER() OVER (PARTITION BY product_id ORDER BY effective_date DESC, id DESC) AS name_rank');

        return DB::query()
            ->fromSub($ranked, 'ranked')
            ->selectRaw('product_id')
            ->selectRaw('MAX(product_name_snapshot) FILTER (WHERE name_rank = 1) AS name')
            ->selectRaw('COALESCE(SUM(allocated_cost), 0) AS cogs_total')
            ->selectRaw('BOOL_OR(allocated_cost IS NULL) AS cost_incomplete')
            ->groupBy('product_id')
            ->orderByDesc('cogs_total')
            ->orderBy('name')
            ->orderBy('product_id')
            ->get()
            ->map(fn (stdClass $row): array => [
                'product_id' => (int) $row->product_id,
                'name' => (string) $row->name,
                'cogs_total' => (int) $row->cogs_total,
                'cost_incomplete' => (bool) $row->cost_incomplete,
            ])
            ->all();
    }
}
