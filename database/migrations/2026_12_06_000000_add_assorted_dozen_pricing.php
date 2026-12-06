<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', static function (Blueprint $table): void {
            $table->json('assorted_dozens')->nullable();
        });

        $this->setPricingModes("'combined_dozen', 'assorted_dozen'");
    }

    public function down(): void
    {
        if (DB::table('order_items')->where('pricing_mode', 'assorted_dozen')->exists()) {
            throw new LogicException('Cannot roll back assorted dozens after an order has used them.');
        }

        $this->setPricingModes("'combined_dozen'");
        Schema::table('orders', static function (Blueprint $table): void {
            $table->dropColumn('assorted_dozens');
        });
        DB::table('order_settings')->where('key', 'assorted_dozen_price')->delete();
    }

    /** @param literal-string $bundles */
    private function setPricingModes(string $bundles): void
    {
        DB::unprepared(<<<SQL
ALTER TABLE order_items DROP CONSTRAINT order_items_pricing_mode_valid;
ALTER TABLE order_items ADD CONSTRAINT order_items_pricing_mode_valid
 CHECK (pricing_mode IN ('unit', 'half_dozen', 'dozen', {$bundles}));
ALTER TABLE order_items DROP CONSTRAINT order_items_product_shape_valid;
ALTER TABLE order_items ADD CONSTRAINT order_items_product_shape_valid CHECK (
 (pricing_mode IN ({$bundles}) AND product_id IS NULL)
 OR (pricing_mode NOT IN ({$bundles}) AND product_id IS NOT NULL));
ALTER TABLE order_items DROP CONSTRAINT order_items_fixed_dozen_snapshot_valid;
ALTER TABLE order_items ADD CONSTRAINT order_items_fixed_dozen_snapshot_valid CHECK (
 pricing_snapshot_version = 1
 OR (((pricing_mode IN ('unit', 'dozen') AND product_id IS NOT NULL)
   OR (pricing_mode IN ({$bundles}) AND product_id IS NULL AND quantity = 1 AND units_count = 12))
  AND cooked_unit_price IS NOT NULL AND cooked_line_total IS NOT NULL AND raw_discount IS NOT NULL
  AND applied_exact_numerator_12 = line_total * 12
  AND cooked_exact_numerator_12 = cooked_line_total * 12
  AND raw_discount_exact_numerator_12 = raw_discount * 12
  AND surcharge_exact_numerator_12 = 0));
SQL);
    }
};
