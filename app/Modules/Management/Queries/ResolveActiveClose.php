<?php

namespace App\Modules\Management\Queries;

use App\Modules\Management\Models\OperationalClose;

/**
 * Resolves the active operational-close boundary: the latest close that has not been
 * reopened, or null when there is none (meaning "all time"). This is the single shared
 * source of the "desde el último cierre" period start, consumed read-only by both the
 * Management financial summary and the Accounting (Contabilidad) range resolver.
 */
final class ResolveActiveClose
{
    public function execute(): ?OperationalClose
    {
        return OperationalClose::query()
            ->whereNull('reopened_at')
            ->orderByDesc('cutoff_date')
            ->orderByDesc('id')
            ->first();
    }
}
