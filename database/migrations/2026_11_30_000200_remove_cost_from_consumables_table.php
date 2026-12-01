<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Cost is tracked per stock addition on consumable_movements instead.
     */
    public function up(): void
    {
        Schema::table('consumables', function (Blueprint $table) {
            $table->dropColumn('cost');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('consumables', function (Blueprint $table) {
            $table->decimal('cost', 10, 2)->nullable()->after('quantity');
        });
    }
};
