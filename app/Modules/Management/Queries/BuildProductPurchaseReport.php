<?php

namespace App\Modules\Management\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Per-item purchase listing over a period: how many times we bought it, the
 * accumulated quantity in its base unit, and the total spend. Source: Management
 * `purchase_lines` snapshots (item_name, base_quantity, base_unit_code,
 * line_total) joined to their `purchases` (effective_date). Reversed purchases
 * are excluded so the listing reflects net, still-standing purchases.
 *
 * All names, units and quantities are the purchase-time snapshot; catalog edits
 * never change them. Quantities are raw base-unit NUMERIC strings (the frontend
 * formats them), spend is whole pesos. Read-only.
 */
final readonly class BuildProductPurchaseReport
{
    /**
     * Ordered by spend desc, then quantity desc, then name, then item id. Pass
     * `$inventoryItemIds` to scope the listing to a specific set of items (the
     * per-product drill-down maps a product to its consumption-component items);
     * an empty array yields no rows, `null` covers every purchased item.
     *
     * @param  list<int>|null  $inventoryItemIds
     * @return array<int, array{inventory_item_id: int, item_name: string, purchase_count: int, base_quantity: string, base_unit_code: string, total_spend: int}>
     */
    public function execute(?string $startDate = null, ?string $endDate = null, ?array $inventoryItemIds = null): array
    {
        if ($inventoryItemIds === []) {
            return [];
        }

        $lines = DB::table('purchase_lines AS lines')
            ->join('purchases', 'purchases.id', '=', 'lines.purchase_id')
            ->whereNotExists(fn (Builder $query) => $query
                ->from('purchase_reversals AS reversals')
                ->whereColumn('reversals.purchase_id', 'purchases.id'))
            ->when($startDate !== null && $endDate !== null, fn (Builder $query) => $query
                ->whereBetween('purchases.effective_date', [$startDate, $endDate]))
            ->when($inventoryItemIds !== null, fn (Builder $query) => $query
                ->whereIn('lines.inventory_item_id', $inventoryItemIds))
            ->selectRaw('lines.inventory_item_id, lines.item_name, lines.base_quantity, lines.base_unit_code, lines.line_total, purchases.effective_date, lines.id');

        $ranked = DB::query()
            ->fromSub($lines, 'lines')
            ->selectRaw('inventory_item_id, item_name, base_quantity, base_unit_code, line_total, ROW_NUMBER() OVER (PARTITION BY inventory_item_id ORDER BY effective_date DESC, id DESC) AS name_rank');

        return DB::query()
            ->fromSub($ranked, 'ranked')
            ->selectRaw('inventory_item_id')
            ->selectRaw('MAX(item_name) FILTER (WHERE name_rank = 1) AS item_name')
            ->selectRaw('MAX(base_unit_code) FILTER (WHERE name_rank = 1) AS base_unit_code')
            ->selectRaw('COUNT(*) AS purchase_count')
            ->selectRaw('COALESCE(SUM(base_quantity), 0) AS base_quantity')
            ->selectRaw('COALESCE(SUM(line_total), 0) AS total_spend')
            ->groupBy('inventory_item_id')
            ->orderByDesc('total_spend')
            ->orderByDesc('base_quantity')
            ->orderBy('item_name')
            ->orderBy('inventory_item_id')
            ->get()
            ->map(fn (stdClass $row): array => [
                'inventory_item_id' => (int) $row->inventory_item_id,
                'item_name' => (string) $row->item_name,
                'purchase_count' => (int) $row->purchase_count,
                'base_quantity' => (string) $row->base_quantity,
                'base_unit_code' => (string) $row->base_unit_code,
                'total_spend' => (int) $row->total_spend,
            ])
            ->all();
    }
}
