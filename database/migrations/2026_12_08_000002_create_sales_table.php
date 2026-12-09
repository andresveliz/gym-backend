<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();

            // Business datetime stored as America/La_Paz wall time.
            $table->dateTime('fecha_venta');
            // The logged-in user that registered the sale.
            $table->foreignId('vendido_por')->constrained('users')->restrictOnDelete();

            $table->decimal('total', 10, 2);
            $table->string('estado', 20)->default('activa'); // activa | anulada

            // Void audit: the original sale row is never deleted.
            $table->text('motivo_anulacion')->nullable();
            $table->foreignId('anulada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('fecha_anulacion')->nullable();

            // Technical retry protection: one unique operation per key.
            $table->string('idempotency_key', 100)->unique();

            $table->timestamps();

            $table->index(['branch_id', 'fecha_venta']);
            $table->index('fecha_venta');
            $table->index('vendido_por');
            $table->index('estado');
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();

            // Snapshots frozen at sale time: later renames or price
            // changes never alter the sale history.
            $table->string('producto_nombre', 100);
            $table->unsignedInteger('cantidad');
            $table->decimal('precio_unitario', 10, 2);
            $table->decimal('subtotal', 10, 2);

            $table->timestamps();

            $table->index('product_id');
            $table->unique(['sale_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
    }
};
