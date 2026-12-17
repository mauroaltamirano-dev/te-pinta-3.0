<?php

namespace App\Modules\Dashboard\Enums;

use App\Modules\Accounting\Support\ResolveAccountingRange;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

enum DashboardPeriod: string
{
    case Today = 'today';
    case Week = 'week';
    case Month = 'month';
    case All = 'all';
    /**
     * "Desde el último cierre": an open-ended range whose start is the active operational
     * close cutoff, or all-time when there is none. It cannot be resolved by calendar math
     * alone, so {@see range()} returns open bounds and the range resolver fills the start
     * from the active close (see {@see ResolveAccountingRange}).
     */
    case SinceClose = 'since_close';

    /** @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null} */
    public function range(CarbonImmutable $today): array
    {
        return match ($this) {
            self::Today => [$today->startOfDay(), $today->startOfDay()],
            self::Week => [
                $today->startOfWeek(CarbonInterface::MONDAY)->startOfDay(),
                $today->endOfWeek(CarbonInterface::SUNDAY)->startOfDay(),
            ],
            self::Month => [
                $today->startOfMonth()->startOfDay(),
                $today->endOfMonth()->startOfDay(),
            ],
            self::All, self::SinceClose => [null, null],
        };
    }
}
