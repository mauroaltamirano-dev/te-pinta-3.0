<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Marks which product consumption definitions were derived from another product (half pizzas
 * from their whole pizza) instead of configured by hand. Additive only: no existing table,
 * trigger or row is touched. A definition without a row here is manual and is never overwritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table inventory_derived_consumptions (
                id bigserial primary key,
                restaurant_id bigint not null
                    default nullif(current_setting('app.current_restaurant_id', true), '')::bigint
                    constraint inventory_derived_consumptions_restaurant_id_foreign references restaurants (id) on delete restrict,
                product_id bigint not null
                    constraint inventory_derived_consumptions_product_id_foreign references products (id) on delete restrict,
                source_product_id bigint not null
                    constraint inventory_derived_consumptions_source_product_id_foreign references products (id) on delete restrict,
                source_version_id bigint null
                    constraint inventory_derived_consumptions_source_version_id_foreign references inventory_product_consumption_versions (id) on delete restrict,
                factor numeric(7, 6) not null,
                created_at timestamp(0) without time zone null,
                updated_at timestamp(0) without time zone null,
                constraint inventory_derived_consumptions_factor_valid check (factor > 0 and factor <= 1),
                constraint inventory_derived_consumptions_distinct check (product_id <> source_product_id),
                constraint inventory_derived_consumptions_product_unique unique (product_id)
            );
            create index inventory_derived_consumptions_restaurant_id_index on inventory_derived_consumptions (restaurant_id);
            create index inventory_derived_consumptions_source_product_id_index on inventory_derived_consumptions (source_product_id);
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('drop table inventory_derived_consumptions');
    }
};
