<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('table_rounds', static function (Blueprint $table): void {
            $table->json('pizza_combinations')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('table_rounds')->whereNotNull('pizza_combinations')->exists()) {
            throw new LogicException('Cannot remove recorded table pizza combinations.');
        }
        Schema::table('table_rounds', static function (Blueprint $table): void {
            $table->dropColumn('pizza_combinations');
        });
    }
};
