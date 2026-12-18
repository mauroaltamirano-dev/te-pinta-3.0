<?php

namespace App\Modules\Management\Queries;

use App\Modules\Management\Models\OperationalClose;
use App\Modules\Orders\Support\OrderBusinessDate;

final readonly class BuildOperationalCloseOverview
{
    public function __construct(private ResolveActiveClose $activeClose, private OrderBusinessDate $businessDate) {}

    /** @return array<string, mixed> */
    public function execute(): array
    {
        $active = $this->activeClose->execute();
        $timezone = $this->businessDate->today()->timezone;

        return [
            'open_period' => [
                'since_date' => $active?->cutoff_date->toDateString(),
                'label' => $active === null ? 'Desde siempre' : 'Desde el '.$active->cutoff_date->format('d/m/Y'),
                'is_all_time' => $active === null,
            ],
            'active_close_id' => $active?->id,
            'can_reopen' => $active !== null,
            'closes' => OperationalClose::query()->with(['closedBy', 'reopenedBy'])
                ->orderByDesc('cutoff_date')->orderByDesc('id')->get()
                ->map(fn (OperationalClose $close): array => [
                    'id' => $close->id,
                    'cutoff_date' => $close->cutoff_date->toDateString(),
                    'note' => $close->note,
                    'closed_by_name' => $close->closedBy?->name,
                    'closed_at' => $close->created_at?->toImmutable()->setTimezone($timezone)->toIso8601String(),
                    'is_active' => $close->id === $active?->id && ! $close->isReopened(),
                    'reopened_at' => $close->reopened_at?->toIso8601String(),
                    'reopened_by_name' => $close->reopenedBy?->name,
                ])->all(),
        ];
    }
}
