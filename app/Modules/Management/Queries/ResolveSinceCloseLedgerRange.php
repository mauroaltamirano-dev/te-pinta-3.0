<?php

namespace App\Modules\Management\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Resolves the "desde el último cierre" range for the Management financial summary, in the ledger
 * date domain (`financial_transactions.effective_date`). The start is the active operational close
 * cutoff; with no active close it falls back to the earliest effective date (all-time), so the
 * summary's period counters restart at the cut while wallet balances stay cumulative. Read-only.
 */
final readonly class ResolveSinceCloseLedgerRange
{
    public function __construct(private ResolveActiveClose $activeClose) {}

    /** @return array{0: string, 1: string} */
    public function execute(CarbonImmutable $today): array
    {
        $active = $this->activeClose->execute();

        $from = $active?->cutoff_date?->toDateString()
            ?? DB::table('financial_transactions')->min('effective_date')
            ?? $today->toDateString();

        return [(string) $from, $today->toDateString()];
    }
}
