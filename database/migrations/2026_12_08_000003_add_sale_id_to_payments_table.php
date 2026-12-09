<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Product sales are charged through the payments ledger so the
        // income reports pick them up: one payment per sale.
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('sale_id')
                ->nullable()
                ->unique()
                ->constrained('sales')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['sale_id']);
            $table->dropForeign(['sale_id']);
            $table->dropColumn('sale_id');
        });

        // Sale payments lose their meaning without the link; membership
        // and guest payments are untouched.
        DB::statement('DELETE FROM payments WHERE sale_id IS NOT NULL');
    }
};
