<?php

namespace App\Modules\Dashboard\Queries;

use App\Modules\Dashboard\Enums\DashboardPeriod;
use App\Modules\Inventory\Support\DecimalMath;
use App\Modules\Orders\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Per-product sales time-series (units + revenue) over a period, bucketed by the
 * shared {@see SalesEvolutionBuckets} rule so a single product's drill-down never
 * drifts from the whole-business {@see BuildSalesEvolution}. Units reuse the same
 * snapshot rule as {@see SnapshotProductUnits} (direct `units_count`; combined
 * dozens contribute each composition part's quantity) and revenue reuses the same
 * attribution as {@see BuildProductSalesReport} (direct `line_total`; combined
 * dozens split by the integer ratio of each part's quantity, remainder to the
 * largest share), only grouped per bucket instead of per product.
 *
 * Every bucket in range is returned in calendar order, zero-filled, so weak days
 * surface as zeros. Read-only; not ledger income.
 */
final readonly class BuildProductSalesEvolution
{
    /** @var array<int, string> */
    private const CONFIRMED_STATUSES = [
        OrderStatus::Waiting->value,
        OrderStatus::Prepared->value,
        OrderStatus::Delivered->value,
    ];

    public function __construct(
        private SalesEvolutionBuckets $buckets,
        private OrderSalesBusinessDate $businessDate,
    ) {}

    /** @return array<int, array{bucket: string, units_count: int, revenue_total: int}> */
    public function execute(int $productId, DashboardPeriod $period, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $expression = $this->buckets->columnExpression($period, 'orders.delivery_period');
        $bucketBindings = $this->buckets->columnBindings($period);
        $startDate = $start->toDateString();
        $endDate = $end->toDateString();

        /** @var array<string, array{units: int, revenue: int}> $totals */
        $totals = [];
        $add = static function (string $bucket, int $units, int $revenue) use (&$totals): void {
            $totals[$bucket] ??= ['units' => 0, 'revenue' => 0];
            $totals[$bucket]['units'] += $units;
            $totals[$bucket]['revenue'] += $revenue;
        };

        // Direct lines: units and revenue attributed straight to the product.
        $this->businessDate->wherePeriod(
            DB::table('order_items AS items')->join('orders', 'orders.id', '=', 'items.order_id'),
            $startDate,
            $endDate,
        )
            ->whereNull('orders.deleted_at')
            ->whereIn('orders.status', self::CONFIRMED_STATUSES)
            ->where('items.product_id', $productId)
            ->selectRaw("{$expression} AS bucket, COALESCE(SUM(items.units_count), 0) AS units, COALESCE(SUM(items.line_total), 0) AS revenue", $bucketBindings)
            ->groupByRaw('bucket')
            ->get()
            ->each(static fn (stdClass $row) => $add((string) $row->bucket, (int) $row->units, (int) $row->revenue));

        // Combined-dozen units for the product: each composition part's quantity.
        $this->businessDate->wherePeriod(
            DB::table('order_item_compositions AS compositions')
                ->join('order_items AS items', 'items.id', '=', 'compositions.order_item_id')
                ->join('orders', 'orders.id', '=', 'items.order_id'),
            $startDate,
            $endDate,
        )
            ->whereNull('orders.deleted_at')
            ->whereIn('orders.status', self::CONFIRMED_STATUSES)
            ->where('compositions.product_id', $productId)
            ->selectRaw("{$expression} AS bucket, COALESCE(SUM(compositions.quantity), 0) AS units", $bucketBindings)
            ->groupByRaw('bucket')
            ->get()
            ->each(static fn (stdClass $row) => $add((string) $row->bucket, (int) $row->units, 0));

        $this->addComposedRevenue($productId, $expression, $bucketBindings, $startDate, $endDate, $add);

        return array_map(
            static fn (string $bucket): array => [
                'bucket' => $bucket,
                'units_count' => $totals[$bucket]['units'] ?? 0,
                'revenue_total' => $totals[$bucket]['revenue'] ?? 0,
            ],
            $this->buckets->keys($period, $start, $end),
        );
    }

    /**
     * Combined-dozen revenue for the product, split per line by the integer ratio
     * of each part's quantity and added to that line's bucket. Only lines that
     * contain the product are loaded.
     *
     * @param  literal-string  $expression
     * @param  list<string>  $bucketBindings
     * @param  callable(string, int, int): void  $add
     */
    private function addComposedRevenue(int $productId, string $expression, array $bucketBindings, string $startDate, string $endDate, callable $add): void
    {
        $lines = $this->businessDate->wherePeriod(
            DB::table('order_items AS items')->join('orders', 'orders.id', '=', 'items.order_id'),
            $startDate,
            $endDate,
        )
            ->whereNull('orders.deleted_at')
            ->whereIn('orders.status', self::CONFIRMED_STATUSES)
            ->whereNull('items.product_id')
            ->where('items.line_total', '>', 0)
            ->whereExists(fn ($query) => $query
                ->from('order_item_compositions AS part')
                ->whereColumn('part.order_item_id', 'items.id')
                ->where('part.product_id', $productId))
            ->selectRaw("items.id, items.line_total, {$expression} AS bucket", $bucketBindings)
            ->get();

        if ($lines->isEmpty()) {
            return;
        }

        $compositions = DB::table('order_item_compositions')
            ->whereIn('order_item_id', $lines->pluck('id'))
            ->orderBy('id')
            ->get(['order_item_id', 'product_id', 'quantity'])
            ->groupBy('order_item_id');

        foreach ($lines as $line) {
            $parts = $compositions->get($line->id);
            if ($parts === null || $parts->isEmpty()) {
                continue;
            }

            $shares = DecimalMath::allocateIntegerByRatios(
                (int) $line->line_total,
                $parts->map(static fn (stdClass $part): string => (string) (int) $part->quantity)->all(),
            );

            $revenue = 0;
            foreach ($parts->values() as $index => $part) {
                if ((int) $part->product_id === $productId) {
                    $revenue += $shares[$index];
                }
            }

            if ($revenue !== 0) {
                $add((string) $line->bucket, 0, $revenue);
            }
        }
    }
}
