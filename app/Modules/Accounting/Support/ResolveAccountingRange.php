<?php

namespace App\Modules\Accounting\Support;

use App\Modules\Dashboard\Enums\DashboardPeriod;
use App\Modules\Dashboard\Queries\OrderSalesBusinessDate;
use App\Modules\Management\Queries\ResolveActiveClose;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Support\OrderBusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Turns a {@see DashboardPeriod} into a concrete [start, end] business-date range
 * shared by the Contabilidad report and its per-product drill-down. For `all`
 * (the open range) it spans the earliest to latest confirmed business activity,
 * defaulting to today when there is none, so both pages agree on "all time". For `since_close`
 * the start is the active operational close cutoff and the end is today; with no active close it
 * resolves identically to `all`, keeping the pre-close default on the all-time view. Read-only.
 */
final readonly class ResolveAccountingRange
{
    /** @var array<int, string> */
    private const CONFIRMED_STATUSES = [
        OrderStatus::Waiting->value,
        OrderStatus::Prepared->value,
        OrderStatus::Delivered->value,
    ];

    public function __construct(
        private OrderBusinessDate $businessDate,
        private OrderSalesBusinessDate $salesBusinessDate,
        private ResolveActiveClose $activeClose,
    ) {}

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function forPeriod(DashboardPeriod $period): array
    {
        $today = $this->businessDate->today();
        [$start, $end] = $period->range($today);

        if ($start !== null && $end !== null) {
            return [$start, $end];
        }

        if ($period === DashboardPeriod::SinceClose) {
            $active = $this->activeClose->execute();
            if ($active !== null) {
                return [$active->cutoff_date, $today];
            }
            // No active close: fall through to the all-time bounds, identical to `all`.
        }

        $salesDate = $this->salesBusinessDate->expression();
        $tz = $this->salesBusinessDate->bindings();
        $bounds = $this->salesBusinessDate->leftJoin(DB::table('orders'))
            ->whereNull('orders.deleted_at')
            ->whereIn('orders.status', self::CONFIRMED_STATUSES)
            ->selectRaw("MIN({$salesDate}) AS start_date, MAX({$salesDate}) AS end_date", [...$tz, ...$tz])
            ->first();

        $start ??= $bounds?->start_date !== null ? CarbonImmutable::parse((string) $bounds->start_date) : $today;
        $end ??= $bounds?->end_date !== null ? CarbonImmutable::parse((string) $bounds->end_date) : $today;

        return [$start, $end];
    }
}
