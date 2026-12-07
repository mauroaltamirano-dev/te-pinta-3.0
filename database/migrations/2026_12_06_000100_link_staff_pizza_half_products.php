<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', static function (Blueprint $table): void {
            $table->foreignId('pizza_whole_product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->index('pizza_whole_product_id');
        });
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_pizza_half_valid CHECK (pizza_whole_product_id IS NULL OR (pricing_family = 'unit' AND pizza_whole_product_id <> id))");
    }

    public function down(): void
    {
        if (DB::table('products')->whereNotNull('pizza_whole_product_id')->exists()) {
            throw new LogicException('Cannot expose staff-only half pizza variants by rolling back their product link.');
        }
        DB::statement('ALTER TABLE products DROP CONSTRAINT products_pizza_half_valid');
        Schema::table('products', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('pizza_whole_product_id');
        });
    }
};
