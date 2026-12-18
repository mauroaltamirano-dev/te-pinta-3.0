<?php

namespace App\Modules\Management\Models;

use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An operational close ("cierre operario"): a recorded accounting period cutoff.
 *
 * It is a reporting marker only — it writes nothing to the ledger and never resets wallet
 * balances. `cutoff_date` is the first business date of the open period it starts (the default
 * reporting `from`). The latest, not-yet-reopened close is the active boundary; reopening it
 * (recorded in `reopened_at`/`reopened_by`) hands the boundary back to the previous close, or
 * all-time when none remains. Rows are immutable except the reopen fields and never deleted.
 *
 * @property int $id
 * @property CarbonImmutable $cutoff_date
 * @property string|null $note
 * @property int $closed_by
 * @property Carbon|null $reopened_at
 * @property int|null $reopened_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class OperationalClose extends Model
{
    protected $fillable = ['cutoff_date', 'note', 'closed_by', 'reopened_at', 'reopened_by'];

    protected function casts(): array
    {
        return [
            'cutoff_date' => 'immutable_date',
            'reopened_at' => 'datetime',
        ];
    }

    public function isReopened(): bool
    {
        return $this->reopened_at !== null;
    }

    /** @return BelongsTo<User, $this> */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reopenedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }
}
