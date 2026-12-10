<?php

namespace App\Modules\Inventory\Console;

use App\Modules\Inventory\Actions\SyncDerivedProductConsumption;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Backfill: derive the consumption of every half pizza from its whole pizza. Idempotent; never overwrites a manual half. */
final class SyncHalfPizzaConsumptionCommand extends Command
{
    protected $signature = 'inventory:sync-half-pizza-consumption {--actor= : Id of the user recorded as author of the derived formulas} {--dry-run : Report what would change and roll everything back}';

    protected $description = 'Derivar el consumo físico de las medias pizzas a partir de su pizza entera, sin tocar las configuradas a mano';

    public function handle(SyncDerivedProductConsumption $sync): int
    {
        $actor = (int) $this->option('actor');
        if ($actor <= 0 || ! DB::table('users')->where('id', $actor)->exists()) {
            $this->error('Indicá --actor=<id de un usuario existente>.');

            return self::FAILURE;
        }
        $dry = (bool) $this->option('dry-run');
        $wholes = DB::table('products')->whereNotNull('pizza_whole_product_id')->whereNull('deleted_at')->distinct()->orderBy('pizza_whole_product_id')->pluck('pizza_whole_product_id');
        $failed = false;
        DB::beginTransaction();
        try {
            foreach ($wholes as $wholeId) {
                try {
                    $r = $sync->forSource((int) $wholeId, $actor);
                } catch (ValidationException $e) {
                    $failed = true;
                    $this->error('Pizza #'.$wholeId.': '.collect($e->errors())->flatten()->implode(' '));

                    continue;
                }
                $this->line('Pizza #'.$wholeId.': derivadas ['.implode(', ', $r['derived']).'] sin cambios ['.implode(', ', $r['unchanged']).'] manuales ['.implode(', ', $r['manual']).']');
            }
        } finally {
            $dry || $failed ? DB::rollBack() : DB::commit();
        }
        $this->info($dry ? 'Simulación: no se guardó nada.' : ($failed ? 'Hubo errores: no se guardó nada.' : 'Listo.'));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
