<?php

namespace App\Modules\Dashboard\Queries;

use App\Modules\Dashboard\Enums\DashboardPeriod;
use App\Modules\Orders\Enums\DeliveryPeriod;
use App\Modules\Orders\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sales time-series over a period, bucketed the same way for the operational
 * dashboard and the accounting report: `today` splits by delivery period;
 * `all` groups by calendar month; any other period is one bucket per day. Every
 * bucket in range is returned in calendar order with zeros filled by the
 * backend, so weak days are visible as zeros rather than gaps.
 *
 * Totals sum confirmed-order `orders.total` (waiting, prepared, delivered) by
 * `delivery_date`. Read-only. Single source so the dashboard and Contabilidad
 * never diverge on bucketing.
 */
final readonly class BuildSalesEvolution
{
    /** @var array<int, string> */
    private const CONFIRMED_STATUSES = [
        OrderStatus::Waiting->value,
        OrderStatus::Prepared->value,
        OrderStatus::Delivered->value,
    ];

    /** @return array<int, array{bucket: string, total: int}> */
    public function execute(DashboardPeriod $period, CarbonImmutable $start, CarbonImmutable $end): array
    {
        if ($period === DashboardPeriod::Today) {
            $totals = DB::table('orders')
                ->whereNull('deleted_at')
                ->where('delivery_date', $start->toDateString())
                ->whereIn('status', self::CONFIRMED_STATUSES)
                ->selectRaw('delivery_period, COALESCE(SUM(total), 0) AS total')
                ->groupBy('delivery_period')
                ->pluck('total', 'delivery_period');

            return array_map(
                fn (DeliveryPeriod $deliveryPeriod): array => [
                    'bucket' => $deliveryPeriod->value,
                    'total' => (int) ($totals[$deliveryPeriod->value] ?? 0),
                ],
                DeliveryPeriod::cases(),
            );
        }

        $bucketExpression = $period === DashboardPeriod::All
            ? "TO_CHAR(delivery_date, 'YYYY-MM')"
            : 'delivery_date::text';
        $totals = DB::table('orders')
            ->whereNull('deleted_at')
            ->whereBetween('delivery_date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('status', self::CONFIRMED_STATUSES)
            ->selectRaw("{$bucketExpression} AS bucket, COALESCE(SUM(total), 0) AS total")
            ->groupByRaw($bucketExpression)
            ->pluck('total', 'bucket');

        $evolution = [];
        $date = $period === DashboardPeriod::All ? $start->startOfMonth() : $start;
        $lastDate = $period === DashboardPeriod::All ? $end->startOfMonth() : $end;
        for (; $date->lessThanOrEqualTo($lastDate); $date = $period === DashboardPeriod::All ? $date->addMonth() : $date->addDay()) {
            $bucket = $period === DashboardPeriod::All ? $date->format('Y-m') : $date->toDateString();
            $evolution[] = [
                'bucket' => $bucket,
                'total' => (int) ($totals[$bucket] ?? 0),
            ];
        }

        return $evolution;
    }
}
