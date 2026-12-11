<?php

use App\Modules\Products\Support\EnabledCategoryTagsBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * category_tag scopes which (global) tags a category enables for its products. Tags stay global
 * entities; this pivot only gates availability. Additive and reversible. The backfill enables,
 * per category, the tags its existing products already use, so turning scoping on never strips an
 * existing product-tag assignment.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table category_tag (
                restaurant_id bigint not null
                    default nullif(current_setting('app.current_restaurant_id', true), '')::bigint
                    constraint category_tag_restaurant_id_foreign references restaurants (id) on delete restrict,
                category_id bigint not null
                    constraint category_tag_category_id_foreign references categories (id) on delete cascade,
                tag_id bigint not null
                    constraint category_tag_tag_id_foreign references tags (id) on delete cascade,
                constraint category_tag_pkey primary key (category_id, tag_id)
            );
            create index category_tag_restaurant_id_index on category_tag (restaurant_id);
            create index category_tag_tag_id_index on category_tag (tag_id);
            SQL);

        (new EnabledCategoryTagsBackfill)->run();
    }

    public function down(): void
    {
        DB::unprepared('drop table category_tag;');
    }
};
