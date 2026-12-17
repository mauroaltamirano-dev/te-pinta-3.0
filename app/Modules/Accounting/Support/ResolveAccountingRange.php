<?php

namespace App\Modules\Accounting\Support;

use App\Modules\Dashboard\Enums\DashboardPeriod;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Support\OrderBusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Turns a {@see DashboardPeriod} into a concrete [start, end] business-date range
 * shared by the Contabilidad report and its per-product drill-down. For `all`
 * (the open range) it spans the earliest to latest confirmed business activity,
 * defaulting to today when there is none, so both pages agree on "all time".
 * Read-only.
 */
final readonly class ResolveAccountingRange
{
    /** @var array<int, string> */
    private const CONFIRMED_STATUSES = [
        OrderStatus::Waiting->value,
        OrderStatus::Prepared->value,
        OrderStatus::Delivered->value,
    ];

    public function __construct(private OrderBusinessDate $businessDate) {}

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function forPeriod(DashboardPeriod $period): array
    {
        $today = $this->businessDate->today();
        [$start, $end] = $period->range($today);

        if ($start !== null && $end !== null) {
            return [$start, $end];
        }

        $bounds = DB::table('orders')
            ->whereNull('deleted_at')
            ->whereIn('status', self::CONFIRMED_STATUSES)
            ->selectRaw('MIN(delivery_date) AS start_date, MAX(delivery_date) AS end_date')
            ->first();

        $start ??= $bounds?->start_date !== null ? CarbonImmutable::parse((string) $bounds->start_date) : $today;
        $end ??= $bounds?->end_date !== null ? CarbonImmutable::parse((string) $bounds->end_date) : $today;

        return [$start, $end];
    }
}
