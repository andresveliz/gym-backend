<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            // Catalog is per branch: every product belongs to one branch
            // with its own price and stock.
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();

            $table->string('nombre', 100);
            $table->text('descripcion')->nullable();
            $table->string('codigo', 30)->nullable();
            $table->decimal('precio', 10, 2);
            $table->unsignedInteger('stock')->default(0);
            $table->string('estado', 20)->default('activo'); // activo | inactivo

            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'estado']);
            // One code per branch; NULL codes are allowed repeatedly.
            $table->unique(['branch_id', 'codigo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
