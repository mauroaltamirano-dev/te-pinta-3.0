<?php

namespace App\Modules\Dashboard\Queries;

use App\Modules\Dashboard\Enums\DashboardPeriod;
use App\Modules\Orders\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sales time-series over a period, bucketed the same way for the operational
 * dashboard and the accounting report via {@see SalesEvolutionBuckets}: `today`
 * splits by delivery period; `all` groups by calendar month; any other period is
 * one bucket per day. Every bucket in range is returned in calendar order with
 * zeros filled by the backend, so weak days are visible as zeros rather than
 * gaps.
 *
 * Totals sum confirmed-order `orders.total` (waiting, prepared, delivered) by
 * `delivery_date`. Read-only.
 */
final readonly class BuildSalesEvolution
{
    /** @var array<int, string> */
    private const CONFIRMED_STATUSES = [
        OrderStatus::Waiting->value,
        OrderStatus::Prepared->value,
        OrderStatus::Delivered->value,
    ];

    public function __construct(private SalesEvolutionBuckets $buckets) {}

    /** @return array<int, array{bucket: string, total: int}> */
    public function execute(DashboardPeriod $period, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $bucketExpression = $this->buckets->columnExpression($period);

        $totals = DB::table('orders')
            ->whereNull('deleted_at')
            ->whereBetween('delivery_date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('status', self::CONFIRMED_STATUSES)
            ->selectRaw("{$bucketExpression} AS bucket, COALESCE(SUM(total), 0) AS total")
            ->groupByRaw($bucketExpression)
            ->pluck('total', 'bucket');

        return array_map(
            static fn (string $bucket): array => [
                'bucket' => $bucket,
                'total' => (int) ($totals[$bucket] ?? 0),
            ],
            $this->buckets->keys($period, $start, $end),
        );
    }
}
