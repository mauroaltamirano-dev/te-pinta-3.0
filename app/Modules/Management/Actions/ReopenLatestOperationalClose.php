<?php

namespace App\Modules\Management\Actions;

use App\Modules\Management\Models\OperationalClose;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reopens the active operational close (the latest not-yet-reopened one), recording who and
 * when. Reopening hands the active boundary back to the previous close, or all-time when none
 * remains. A reopen is final (the database guard rejects re-reopening). The active row is locked
 * for update so two concurrent requests cannot reopen the same close twice.
 */
final readonly class ReopenLatestOperationalClose
{
    public function execute(int $userId, CarbonImmutable $now): OperationalClose
    {
        return DB::transaction(function () use ($userId, $now): OperationalClose {
            $active = OperationalClose::query()
                ->whereNull('reopened_at')
                ->orderByDesc('cutoff_date')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($active === null) {
                throw ValidationException::withMessages([
                    'close' => 'No hay un cierre activo para reabrir.',
                ]);
            }

            $active->forceFill([
                'reopened_at' => $now,
                'reopened_by' => $userId,
            ])->save();

            return $active;
        });
    }
}
