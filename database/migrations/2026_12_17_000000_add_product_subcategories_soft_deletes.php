<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Add soft deletion to product subcategories. Additive only: a new nullable deleted_at column.
 * Deleting a product category now soft-deletes its subcategories in the same transaction (Slice 2c),
 * so no subcategory is left dangling under a removed category while staying recoverable.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table product_subcategories add column deleted_at timestamp(0) without time zone null;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            alter table product_subcategories drop column deleted_at;
            SQL);
    }
};
