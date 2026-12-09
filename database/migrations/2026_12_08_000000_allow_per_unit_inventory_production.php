<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
ALTER TABLE inventory_recipe_versions ADD COLUMN scale_by_output boolean NOT NULL DEFAULT false;
CREATE OR REPLACE FUNCTION inventory_validate_per_unit_recipe() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF NEW.scale_by_output AND (NEW.expected_output_base_quantity<>1 OR
  (SELECT code FROM inventory_units WHERE id=NEW.output_unit_id) IS DISTINCT FROM 'unit') THEN
  RAISE EXCEPTION 'A per-unit recipe must output one unit' USING ERRCODE='23514';
 END IF;
 RETURN NEW;
END; $$;
CREATE TRIGGER inventory_validate_per_unit_recipe BEFORE INSERT ON inventory_recipe_versions
FOR EACH ROW EXECUTE FUNCTION inventory_validate_per_unit_recipe();
SQL);
        DB::unprepared($this->productionReconcile(perUnit: true));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        if (DB::table('inventory_recipe_versions')->where('scale_by_output', true)->exists()) {
            throw new RuntimeException('Cannot remove per-unit production while recipe history uses it.');
        }

        DB::unprepared($this->productionReconcile(perUnit: false));
        DB::unprepared(<<<'SQL'
DROP TRIGGER inventory_validate_per_unit_recipe ON inventory_recipe_versions;
DROP FUNCTION inventory_validate_per_unit_recipe();
ALTER TABLE inventory_recipe_versions DROP COLUMN scale_by_output;
SQL);
    }

    /** @return literal-string */
    private function productionReconcile(bool $perUnit): string
    {
        $outputRule = $perUnit ? "OR (v.scale_by_output AND (u.code<>'unit' OR b.actual_output_base_quantity<>trunc(b.actual_output_base_quantity)))" : '';
        $quantity = $perUnit ? '-base_quantity * (CASE WHEN v.scale_by_output THEN b.actual_output_base_quantity ELSE 1 END)' : '-base_quantity';

        return <<<SQL
CREATE OR REPLACE FUNCTION inventory_production_reconcile() RETURNS trigger LANGUAGE plpgsql AS \$\$
DECLARE b inventory_production_batches%ROWTYPE; v inventory_recipe_versions%ROWTYPE; t inventory_transactions%ROWTYPE; u inventory_units%ROWTYPE; r inventory_production_reversals%ROWTYPE; o inventory_transactions%ROWTYPE;
DECLARE n bigint; known bigint; subtotal bigint;
BEGIN
 IF TG_TABLE_NAME='inventory_transactions' THEN
  IF NEW.type='production' THEN SELECT * INTO b FROM inventory_production_batches WHERE inventory_transaction_id=NEW.id;
   IF b.id IS NULL THEN RAISE EXCEPTION 'Production requires its exact batch source' USING ERRCODE='23514'; END IF;
  ELSIF NEW.type='reversal' THEN
   SELECT * INTO o FROM inventory_transactions WHERE id=NEW.reversal_of_id;
   IF o.type<>'production' THEN RETURN NEW; END IF;
   SELECT * INTO r FROM inventory_production_reversals WHERE inventory_transaction_id=NEW.id;
   IF r.id IS NULL THEN RAISE EXCEPTION 'Production reversal requires its source' USING ERRCODE='23514'; END IF;
   SELECT * INTO b FROM inventory_production_batches WHERE id=r.production_batch_id;
  ELSE RETURN NEW; END IF;
 ELSIF TG_TABLE_NAME='inventory_production_reversals' THEN
  SELECT * INTO r FROM inventory_production_reversals WHERE id=NEW.id;
  SELECT * INTO b FROM inventory_production_batches WHERE id=r.production_batch_id;
 ELSE SELECT * INTO b FROM inventory_production_batches WHERE id=NEW.id;
 END IF;
 SELECT * INTO v FROM inventory_recipe_versions WHERE id=b.recipe_version_id;
 SELECT * INTO t FROM inventory_transactions WHERE id=b.inventory_transaction_id;
 SELECT * INTO u FROM inventory_units WHERE id=b.output_unit_id;
 IF t.id IS NULL OR t.type<>'production' OR t.source_type<>'production' OR t.source_id IS DISTINCT FROM b.id::text
 OR t.created_by IS DISTINCT FROM b.created_by OR t.effective_date IS DISTINCT FROM b.effective_date
 OR b.output_inventory_item_id IS DISTINCT FROM v.output_inventory_item_id OR NOT v.is_sealed
 OR b.expected_output_base_quantity IS DISTINCT FROM v.expected_output_base_quantity
 OR b.actual_output_base_quantity IS DISTINCT FROM b.actual_output_quantity*u.factor_to_base
 OR u.family IS DISTINCT FROM (SELECT unit_family FROM inventory_items WHERE id=b.output_inventory_item_id)
 {$outputRule} THEN
  RAISE EXCEPTION 'Production batch provenance or actual conversion mismatch' USING ERRCODE='23514';
 END IF;
 -- Formula and movements are compared as multisets; no extra or duplicate facts can hide behind a count.
 IF EXISTS((SELECT inventory_item_id,quantity FROM inventory_stock_movements WHERE inventory_transaction_id=t.id
 EXCEPT ALL (SELECT inventory_item_id,{$quantity} FROM inventory_recipe_ingredients WHERE recipe_version_id=v.id
 UNION ALL SELECT b.output_inventory_item_id,b.actual_output_base_quantity)))
 OR (SELECT count(*) FROM inventory_stock_movements WHERE inventory_transaction_id=t.id)<>(SELECT count(*)+1 FROM inventory_recipe_ingredients WHERE recipe_version_id=v.id) THEN
  RAISE EXCEPTION 'Production movements must match recipe and actual output' USING ERRCODE='23514';
 END IF;
 SELECT count(*),count(allocated_cost),COALESCE(sum(allocated_cost),0) INTO n,known,subtotal
 FROM inventory_production_cost_allocations WHERE production_batch_id=b.id AND reversal_of_id IS NULL;
 IF n<>(SELECT count(*) FROM inventory_recipe_ingredients WHERE recipe_version_id=v.id)
 OR (b.total_cost IS NOT NULL AND (known<>n OR b.total_cost<>subtotal)) OR (b.total_cost IS NULL AND known=n)
 OR EXISTS(SELECT 1 FROM inventory_production_cost_allocations a
 LEFT JOIN inventory_stock_movements m ON m.id=a.stock_movement_id LEFT JOIN inventory_cost_layers l ON l.id=a.inventory_cost_layer_id
 WHERE a.production_batch_id=b.id AND a.reversal_of_id IS NULL AND (m.inventory_transaction_id IS DISTINCT FROM t.id
 OR m.quantity IS DISTINCT FROM -a.allocated_quantity OR a.method<>'moving_weighted_average'
 OR (a.allocated_cost IS NULL) IS DISTINCT FROM (a.inventory_cost_layer_id IS NULL)
 OR (a.allocated_cost IS NOT NULL AND (l.stock_movement_id IS DISTINCT FROM m.id OR l.total_cost IS DISTINCT FROM -a.allocated_cost OR l.valuation_warning IS DISTINCT FROM a.fallback)))) THEN
  RAISE EXCEPTION 'Production allocations and cost coverage must reconcile' USING ERRCODE='23514';
 END IF;
 IF b.cost_coverage IS DISTINCT FROM (CASE WHEN known=n THEN
    CASE WHEN EXISTS(SELECT 1 FROM inventory_production_cost_allocations WHERE production_batch_id=b.id AND reversal_of_id IS NULL AND fallback IS NOT NULL) THEN 'unreliable' ELSE 'complete' END
   WHEN known=0 THEN 'unknown' ELSE 'partial' END)
 OR jsonb_typeof(b.operational_warnings)<>'array'
 OR jsonb_array_length(b.operational_warnings)<>(SELECT count(*) FROM inventory_production_cost_allocations WHERE production_batch_id=b.id AND reversal_of_id IS NULL AND fallback IS NOT NULL)
 OR EXISTS(SELECT 1 FROM inventory_production_cost_allocations a JOIN inventory_stock_movements m ON m.id=a.stock_movement_id
    WHERE a.production_batch_id=b.id AND a.reversal_of_id IS NULL AND a.fallback IS NOT NULL
    AND NOT b.operational_warnings @> jsonb_build_array(jsonb_build_object('inventory_item_id',m.inventory_item_id,'code',a.fallback)))
 OR EXISTS(SELECT 1 FROM inventory_cost_layers WHERE inventory_transaction_id=t.id AND inventory_item_id=b.output_inventory_item_id
   AND valuation_warning IS DISTINCT FROM (CASE WHEN b.cost_coverage='unreliable' THEN 'unreliable_input' ELSE NULL END)) THEN
  RAISE EXCEPTION 'Production coverage and warning provenance must reconcile' USING ERRCODE='23514';
 END IF;
 IF (b.total_cost IS NULL AND EXISTS(SELECT 1 FROM inventory_cost_layers WHERE inventory_transaction_id=t.id AND inventory_item_id=b.output_inventory_item_id))
 OR (b.total_cost IS NOT NULL AND (SELECT count(*) FROM inventory_cost_layers WHERE inventory_transaction_id=t.id AND inventory_item_id=b.output_inventory_item_id AND total_cost=b.total_cost)<>1)
 OR (SELECT count(*) FROM inventory_cost_layers WHERE inventory_transaction_id=t.id)<>known+(CASE WHEN b.total_cost IS NULL THEN 0 ELSE 1 END) THEN
  RAISE EXCEPTION 'Output cost must transfer known input costs, never invent zero' USING ERRCODE='23514';
 END IF;
 IF r.id IS NOT NULL THEN
  SELECT * INTO o FROM inventory_transactions WHERE id=r.inventory_transaction_id;
  IF o.reversal_of_id IS DISTINCT FROM t.id OR o.type<>'reversal' OR o.source_type<>'reversal' OR o.source_id IS DISTINCT FROM t.id::text
  OR o.effective_date IS DISTINCT FROM r.effective_date OR o.created_by IS DISTINCT FROM r.created_by OR btrim(r.reason)='' THEN
   RAISE EXCEPTION 'Production reversal provenance mismatch' USING ERRCODE='23514';
  END IF;
  IF (SELECT count(*) FROM inventory_stock_movements WHERE inventory_transaction_id=o.id)<>(SELECT count(*) FROM inventory_stock_movements WHERE inventory_transaction_id=t.id)
  OR EXISTS(SELECT inventory_item_id,unit_id,quantity FROM inventory_stock_movements WHERE inventory_transaction_id=o.id
   EXCEPT ALL SELECT inventory_item_id,unit_id,-quantity FROM inventory_stock_movements WHERE inventory_transaction_id=t.id)
  OR (SELECT count(*) FROM inventory_cost_layers WHERE inventory_transaction_id=o.id)<>(SELECT count(*) FROM inventory_cost_layers WHERE inventory_transaction_id=t.id)
  OR (SELECT count(*) FROM inventory_production_cost_allocations WHERE production_batch_id=b.id AND reversal_of_id IS NOT NULL)<>n
  OR EXISTS(SELECT 1 FROM inventory_production_cost_allocations a JOIN inventory_production_cost_allocations orig ON orig.id=a.reversal_of_id
   JOIN inventory_stock_movements m ON m.id=a.stock_movement_id LEFT JOIN inventory_cost_layers l ON l.id=a.inventory_cost_layer_id
   WHERE a.production_batch_id=b.id AND (orig.production_batch_id IS DISTINCT FROM b.id OR a.allocated_quantity IS DISTINCT FROM -orig.allocated_quantity
   OR a.allocated_cost IS DISTINCT FROM -orig.allocated_cost OR a.basis_quantity IS DISTINCT FROM -orig.basis_quantity
   OR a.basis_total_cost IS DISTINCT FROM -orig.basis_total_cost OR a.method IS DISTINCT FROM orig.method OR a.fallback IS DISTINCT FROM orig.fallback
   OR m.inventory_transaction_id IS DISTINCT FROM o.id OR m.quantity IS DISTINCT FROM -a.allocated_quantity
   OR (orig.inventory_cost_layer_id IS NULL) IS DISTINCT FROM (a.inventory_cost_layer_id IS NULL)
   OR (orig.inventory_cost_layer_id IS NOT NULL AND l.reversal_of_id IS DISTINCT FROM orig.inventory_cost_layer_id))) THEN
   RAISE EXCEPTION 'Production reversal must exactly compensate historical facts' USING ERRCODE='23514';
  END IF;
 END IF;
 RETURN NEW;
END; \$\$;
SQL;
    }
};
