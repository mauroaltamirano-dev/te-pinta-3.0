<?php

namespace App\Modules\Dashboard\Queries;

use App\Modules\Orders\Enums\OrderStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Single source of the snapshot product-unit rule shared by the operational
 * dashboard's product ranking and the accounting sales report: direct order
 * lines contribute `units_count`; combined-dozen lines contribute each
 * composition part's quantity; product names come from the snapshot (never the
 * current catalog), keeping the most recent sold name per product.
 *
 * It only builds the query; callers aggregate and order it. Keeping the rule in
 * one place prevents the two readers from drifting apart. Read-only.
 */
final readonly class SnapshotProductUnits
{
    /** @var array<int, string> */
    private const CONFIRMED_STATUSES = [
        OrderStatus::Waiting->value,
        OrderStatus::Prepared->value,
        OrderStatus::Delivered->value,
    ];

    public function __construct(private OrderSalesBusinessDate $businessDate) {}

    /**
     * Ranked per-product units over confirmed, non-deleted orders in the given
     * delivery-date range (or all time when both dates are null). Each row:
     * `product_id`, `product_name`, `units_count`, `name_rank` (1 = most recent
     * snapshot name for that product).
     */
    public function rankedSubquery(?string $startDate, ?string $endDate): Builder
    {
        $hasRange = $startDate !== null && $endDate !== null;
        $inRange = fn (Builder $query): Builder => $this->businessDate->wherePeriod($query, (string) $startDate, (string) $endDate);

        $directItems = DB::table('order_items AS items')
            ->join('orders', 'orders.id', '=', 'items.order_id')
            ->whereNull('orders.deleted_at')
            ->whereIn('orders.status', self::CONFIRMED_STATUSES)
            ->whereNotNull('items.product_id')
            ->when($hasRange, $inRange)
            ->selectRaw('items.product_id, items.product_name, items.order_id, items.units_count');

        $composedItems = DB::table('order_item_compositions AS compositions')
            ->join('order_items AS items', 'items.id', '=', 'compositions.order_item_id')
            ->join('orders', 'orders.id', '=', 'items.order_id')
            ->whereNull('orders.deleted_at')
            ->whereIn('orders.status', self::CONFIRMED_STATUSES)
            ->when($hasRange, $inRange)
            ->selectRaw('compositions.product_id, compositions.product_name, items.order_id, compositions.quantity AS units_count');

        return DB::query()
            ->fromSub($directItems->unionAll($composedItems), 'product_units')
            ->selectRaw('product_id, product_name, units_count, ROW_NUMBER() OVER (PARTITION BY product_id ORDER BY order_id DESC, product_name ASC) AS name_rank');
    }
}
