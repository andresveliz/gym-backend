<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->string('nombre', 100);
            $table->text('descripcion')->nullable();
            $table->string('tipo_membresia', 20);
            $table->unsignedInteger('dias_duracion')->nullable();
            $table->unsignedInteger('total_sesiones')->nullable();
            $table->decimal('precio', 10, 2);
            $table->string('access_scope', 20)->default('single_branch');
            $table->boolean('domingo_acceso')->default(false);
            $table->string('estado', 20)->default('activo')->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_plans');
    }
};
