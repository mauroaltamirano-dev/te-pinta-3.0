<?php

namespace App\Modules\Dashboard\Queries;

use App\Modules\Dashboard\Enums\DashboardPeriod;
use App\Modules\Orders\Enums\DeliveryPeriod;
use Carbon\CarbonImmutable;

/**
 * Single source of the sales time-series bucketing shared by the whole-business
 * {@see BuildSalesEvolution} and the per-product {@see BuildProductSalesEvolution}:
 * `today` splits by delivery period; `all` groups by calendar month; any other
 * period is one bucket per day. Keeping the bucket key SQL and the ordered,
 * zero-filled key list in one place stops the two readers from drifting.
 *
 * It computes no totals and reads nothing; callers group by {@see columnExpression}
 * and project onto {@see keys}. Date-based buckets (`all`, per day) key off the
 * derived sales business date ({@see OrderSalesBusinessDate}) so dine-in orders
 * without a `delivery_date` bucket at their real sales date rather than being
 * dropped; callers must left-join `table_sessions` accordingly. The `today`
 * bucket keys off the delivery period (a schedule sub-grouping), unchanged.
 * Read-only.
 */
final readonly class SalesEvolutionBuckets
{
    public function __construct(private OrderSalesBusinessDate $businessDate) {}

    /**
     * SQL expression that maps an order row to its bucket key. Date buckets use
     * the sales business date expression (which references `orders` and
     * `table_sessions`, left-joined by the caller, and carries the time-zone
     * placeholders bound by {@see columnBindings()}); the `today` bucket uses the
     * given delivery-period column (qualify it when joining).
     *
     * @param  literal-string  $deliveryPeriodColumn
     * @return literal-string
     */
    public function columnExpression(
        DashboardPeriod $period,
        string $deliveryPeriodColumn = 'delivery_period',
    ): string {
        $salesDate = $this->businessDate->expression();

        return match ($period) {
            DashboardPeriod::Today => $deliveryPeriodColumn,
            DashboardPeriod::All => "TO_CHAR({$salesDate}, 'YYYY-MM')",
            default => "({$salesDate})::text",
        };
    }

    /**
     * Bindings for one occurrence of {@see columnExpression()} in a select or
     * group-by clause: the time-zone bindings for date buckets, none for `today`
     * (which keys off the delivery period, not the business date).
     *
     * @return list<string>
     */
    public function columnBindings(DashboardPeriod $period): array
    {
        return $period === DashboardPeriod::Today ? [] : $this->businessDate->bindings();
    }

    /**
     * The ordered bucket keys covering the whole [start, end] range, so weak
     * buckets surface as zeros rather than gaps.
     *
     * @return list<string>
     */
    public function keys(DashboardPeriod $period, CarbonImmutable $start, CarbonImmutable $end): array
    {
        if ($period === DashboardPeriod::Today) {
            return array_map(
                static fn (DeliveryPeriod $deliveryPeriod): string => $deliveryPeriod->value,
                DeliveryPeriod::cases(),
            );
        }

        $keys = [];
        $date = $period === DashboardPeriod::All ? $start->startOfMonth() : $start;
        $lastDate = $period === DashboardPeriod::All ? $end->startOfMonth() : $end;
        for (; $date->lessThanOrEqualTo($lastDate); $date = $period === DashboardPeriod::All ? $date->addMonth() : $date->addDay()) {
            $keys[] = $period === DashboardPeriod::All ? $date->format('Y-m') : $date->toDateString();
        }

        return $keys;
    }
}
