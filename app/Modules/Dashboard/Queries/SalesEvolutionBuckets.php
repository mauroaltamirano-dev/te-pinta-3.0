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
 * and project onto {@see keys}. Read-only.
 */
final readonly class SalesEvolutionBuckets
{
    /**
     * SQL expression that maps an order row to its bucket key, over the given
     * `delivery_date` / `delivery_period` columns (qualify them when joining).
     *
     * @param  literal-string  $deliveryDateColumn
     * @param  literal-string  $deliveryPeriodColumn
     * @return literal-string
     */
    public function columnExpression(
        DashboardPeriod $period,
        string $deliveryDateColumn = 'delivery_date',
        string $deliveryPeriodColumn = 'delivery_period',
    ): string {
        return match ($period) {
            DashboardPeriod::Today => $deliveryPeriodColumn,
            DashboardPeriod::All => "TO_CHAR({$deliveryDateColumn}, 'YYYY-MM')",
            default => "{$deliveryDateColumn}::text",
        };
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
