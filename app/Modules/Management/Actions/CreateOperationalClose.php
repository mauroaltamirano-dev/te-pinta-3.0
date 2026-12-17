<?php

namespace App\Modules\Management\Actions;

use App\Modules\Management\Models\OperationalClose;
use App\Modules\Management\Queries\ResolveActiveClose;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records a new operational close. The close is a reporting marker only: it writes nothing to
 * the ledger and never touches wallet balances. Its `cutoff_date` becomes the active default
 * reporting boundary ("desde el último cierre"). The cutoff cannot be in the future and must be
 * strictly after the current active close (the boundary only moves forward). A per-restaurant
 * advisory lock serialises concurrent closes so the monotonic check and the partial-unique index
 * agree.
 */
final readonly class CreateOperationalClose
{
    public function __construct(private ResolveActiveClose $activeClose) {}

    public function execute(CarbonImmutable $cutoffDate, int $userId, ?string $note, CarbonImmutable $today): OperationalClose
    {
        $note = $note !== null ? trim($note) : null;
        if ($note === '') {
            $note = null;
        }

        return DB::transaction(function () use ($cutoffDate, $userId, $note, $today): OperationalClose {
            DB::statement('select pg_advisory_xact_lock(hashtext(?))', ['operational_close:'.$this->restaurantKey()]);

            if ($cutoffDate->greaterThan($today)) {
                throw ValidationException::withMessages([
                    'cutoff_date' => 'La fecha de cierre no puede ser posterior a hoy.',
                ]);
            }

            $active = $this->activeClose->execute();
            if ($active !== null && ! $cutoffDate->greaterThan($active->cutoff_date)) {
                throw ValidationException::withMessages([
                    'cutoff_date' => 'La fecha de cierre debe ser posterior al último cierre activo.',
                ]);
            }

            return OperationalClose::query()->create([
                'cutoff_date' => $cutoffDate->toDateString(),
                'note' => $note,
                'closed_by' => $userId,
            ]);
        });
    }

    private function restaurantKey(): string
    {
        return (string) DB::selectOne("select current_setting('app.current_restaurant_id', true) as id")->id;
    }
}
