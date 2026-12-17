<?php

namespace App\Modules\Dashboard\Queries;

use App\Modules\Inventory\Support\DecimalMath;
use App\Modules\Management\Queries\BuildManagementFinancialSummary;
use App\Modules\Orders\Enums\OrderStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Full per-product sales listing (units + revenue) from order snapshots, over a
 * delivery-date period. It reuses the exact snapshot-unit rule of
 * {@see BuildOperationalDashboard}: direct lines contribute `units_count`;
 * combined dozens contribute each composition part's quantity; product names
 * come from the snapshot (never the current catalog), so sold-then-renamed or
 * soft-deleted products keep their historical name.
 *
 * Revenue is attributed per product from the same snapshots: a direct line's
 * `line_total` goes to its product; a combined-dozen line has no per-part total,
 * so its `line_total` is split across its composition parts by the integer ratio
 * of each part's quantity (remainder to the largest fractional share), which
 * conserves the line total exactly in whole pesos.
 *
 * Read-only: it never writes, and it is not ledger income (see
 * {@see BuildManagementFinancialSummary}).
 */
final readonly class BuildProductSalesReport
{
    /** @var array<int, string> */
    private const CONFIRMED_STATUSES = [
        OrderStatus::Waiting->value,
        OrderStatus::Prepared->value,
        OrderStatus::Delivered->value,
    ];

    public function __construct(
        private SnapshotProductUnits $productUnits,
        private OrderSalesBusinessDate $businessDate,
    ) {}

    /**
     * Ordered by revenue desc, then units desc, then name, then id.
     *
     * @return array<int, array{product_id: int, name: string, units_count: int, revenue_total: int}>
     */
    public function execute(?string $startDate = null, ?string $endDate = null): array
    {
        $units = $this->unitsByProduct($startDate, $endDate);

        if ($units === []) {
            return [];
        }

        $revenue = $this->revenueByProduct($startDate, $endDate);

        $rows = [];
        foreach ($units as $productId => $unit) {
            $rows[] = [
                'product_id' => $productId,
                'name' => $unit['name'],
                'units_count' => $unit['units_count'],
                'revenue_total' => $revenue[$productId] ?? 0,
            ];
        }

        usort($rows, static fn (array $left, array $right): int => $right['revenue_total'] <=> $left['revenue_total']
            ?: $right['units_count'] <=> $left['units_count']
            ?: strcmp($left['name'], $right['name'])
            ?: $left['product_id'] <=> $right['product_id']);

        return $rows;
    }

    /**
     * Per-product units and the snapshot name, using the same union + most-recent
     * naming rule as the operational dashboard's product ranking.
     *
     * @return array<int, array{name: string, units_count: int}>
     */
    private function unitsByProduct(?string $startDate, ?string $endDate): array
    {
        return DB::query()
            ->fromSub($this->productUnits->rankedSubquery($startDate, $endDate), 'ranked_product_units')
            ->selectRaw('product_id, MAX(product_name) FILTER (WHERE name_rank = 1) AS name, SUM(units_count) AS units_count')
            ->groupBy('product_id')
            ->get()
            ->mapWithKeys(fn (stdClass $row): array => [
                (int) $row->product_id => [
                    'name' => (string) $row->name,
                    'units_count' => (int) $row->units_count,
                ],
            ])
            ->all();
    }

    /**
     * Per-product revenue in whole pesos: direct line totals plus the
     * quantity-weighted split of each combined-dozen line total.
     *
     * @return array<int, int>
     */
    private function revenueByProduct(?string $startDate, ?string $endDate): array
    {
        $inRange = fn (Builder $query): Builder => $this->businessDate->wherePeriod($query, (string) $startDate, (string) $endDate);

        $revenue = DB::table('order_items AS items')
            ->join('orders', 'orders.id', '=', 'items.order_id')
            ->whereNull('orders.deleted_at')
            ->whereIn('orders.status', self::CONFIRMED_STATUSES)
            ->whereNotNull('items.product_id')
            ->when($this->hasRange($startDate, $endDate), $inRange)
            ->selectRaw('items.product_id, COALESCE(SUM(items.line_total), 0) AS revenue')
            ->groupBy('items.product_id')
            ->get()
            ->mapWithKeys(fn (stdClass $row): array => [(int) $row->product_id => (int) $row->revenue])
            ->all();

        $composedLines = DB::table('order_items AS items')
            ->join('orders', 'orders.id', '=', 'items.order_id')
            ->whereNull('orders.deleted_at')
            ->whereIn('orders.status', self::CONFIRMED_STATUSES)
            ->whereNull('items.product_id')
            ->where('items.line_total', '>', 0)
            ->when($this->hasRange($startDate, $endDate), $inRange)
            ->select(['items.id', 'items.line_total'])
            ->get();

        if ($composedLines->isEmpty()) {
            return $revenue;
        }

        $compositions = DB::table('order_item_compositions')
            ->whereIn('order_item_id', $composedLines->pluck('id'))
            ->orderBy('id')
            ->get(['order_item_id', 'product_id', 'quantity'])
            ->groupBy('order_item_id');

        foreach ($composedLines as $line) {
            $parts = $compositions->get($line->id);
            if ($parts === null || $parts->isEmpty()) {
                continue;
            }

            $shares = DecimalMath::allocateIntegerByRatios(
                (int) $line->line_total,
                $parts->map(fn (stdClass $part): string => (string) (int) $part->quantity)->all(),
            );

            foreach ($parts->values() as $index => $part) {
                $productId = (int) $part->product_id;
                $revenue[$productId] = ($revenue[$productId] ?? 0) + $shares[$index];
            }
        }

        return $revenue;
    }

    private function hasRange(?string $startDate, ?string $endDate): bool
    {
        return $startDate !== null && $endDate !== null;
    }
}
