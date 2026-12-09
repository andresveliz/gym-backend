<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Optional expiration date: null means the product never
            // expires. Past dates are allowed (stock received expired).
            $table->date('fecha_vencimiento')->nullable()->after('stock');

            $table->index('fecha_vencimiento');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['fecha_vencimiento']);
            $table->dropColumn('fecha_vencimiento');
        });
    }
};
