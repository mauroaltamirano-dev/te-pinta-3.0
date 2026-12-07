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
            $table->json('pizza_combinations')->nullable();
        });
        $this->setPricingModes(true);
    }

    public function down(): void
    {
        if (DB::table('order_items')->where('pricing_mode', 'combined_pizza')->exists()) {
            throw new LogicException('Cannot roll back combined-pizza snapshots after an order has used them.');
        }
        $this->setPricingModes(false);
        Schema::table('orders', static function (Blueprint $table): void {
            $table->dropColumn('pizza_combinations');
        });
    }

    private function setPricingModes(bool $combinedPizza): void
    {
        $dozens = "'combined_dozen', 'assorted_dozen'";
        $bundles = $combinedPizza ? $dozens.", 'combined_pizza'" : $dozens;
        $pizzaShape = $combinedPizza ? "OR (pricing_mode = 'combined_pizza' AND product_id IS NULL AND quantity > 0 AND units_count = quantity)" : '';
        DB::unprepared(<<<SQL
ALTER TABLE order_items DROP CONSTRAINT order_items_pricing_mode_valid;
ALTER TABLE order_items ADD CONSTRAINT order_items_pricing_mode_valid CHECK (pricing_mode IN ('unit', 'half_dozen', 'dozen', {$bundles}));
ALTER TABLE order_items DROP CONSTRAINT order_items_product_shape_valid;
ALTER TABLE order_items ADD CONSTRAINT order_items_product_shape_valid CHECK (
 (pricing_mode IN ({$bundles}) AND product_id IS NULL)
 OR (pricing_mode NOT IN ({$bundles}) AND product_id IS NOT NULL));
ALTER TABLE order_items DROP CONSTRAINT order_items_fixed_dozen_snapshot_valid;
ALTER TABLE order_items ADD CONSTRAINT order_items_fixed_dozen_snapshot_valid CHECK (
 pricing_snapshot_version = 1
 OR (((pricing_mode IN ('unit', 'dozen') AND product_id IS NOT NULL)
   OR (pricing_mode IN ({$dozens}) AND product_id IS NULL AND quantity = 1 AND units_count = 12)
   {$pizzaShape})
  AND cooked_unit_price IS NOT NULL AND cooked_line_total IS NOT NULL AND raw_discount IS NOT NULL
  AND applied_exact_numerator_12 = line_total * 12
  AND cooked_exact_numerator_12 = cooked_line_total * 12
  AND raw_discount_exact_numerator_12 = raw_discount * 12
  AND surcharge_exact_numerator_12 = 0));
SQL);
    }
};
