<?php

use App\Modules\Products\Support\CategoryCapabilityBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Per-category capability flags: price type (simple default, empanada, pizza) and the
 * ingredients/description toggles. Additive and reversible. The backfill derives each column
 * from the products a category already owns so the upgrade preserves what is visible today;
 * it never changes a product's own pricing family. Categories whose products mix families are
 * reported for later manual resolution.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table categories add column price_type varchar(20) not null default 'simple';
            alter table categories add column ingredients_enabled boolean not null default false;
            alter table categories add column description_enabled boolean not null default true;
            alter table categories add constraint categories_price_type_valid
                check (price_type in ('simple', 'empanada', 'pizza'));
            SQL);

        $mixed = (new CategoryCapabilityBackfill)->run();

        if ($mixed !== []) {
            $names = implode(', ', array_map(static fn (array $c): string => "{$c['name']} (#{$c['id']})", $mixed));
            fwrite(STDERR, "[category-capabilities] Mixed-family categories set to their dominant price type; review manually: {$names}\n");
        }
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            alter table categories drop constraint categories_price_type_valid;
            alter table categories drop column description_enabled;
            alter table categories drop column ingredients_enabled;
            alter table categories drop column price_type;
            SQL);
    }
};
