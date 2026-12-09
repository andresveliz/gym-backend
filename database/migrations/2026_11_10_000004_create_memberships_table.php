<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('membership_plan_id')->constrained('membership_plans')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('promotion_id')->nullable()->constrained('promotions')->nullOnDelete();

            $table->date('fecha_inicio');
            $table->date('fecha_fin')->nullable();

            // Snapshots of the plan conditions at contract time.
            $table->string('tipo_membresia_snapshot', 20);
            $table->unsignedInteger('dias_duracion_snapshot')->nullable();
            $table->unsignedInteger('total_sesiones_snapshot')->nullable();
            $table->string('access_scope_snapshot', 20);
            $table->boolean('domingo_acceso_snapshot')->default(false);

            $table->decimal('precio_original', 10, 2);
            $table->decimal('cantidad_descuento', 10, 2)->default(0);
            $table->decimal('precio_final', 10, 2);

            $table->string('estado', 20)->default('pendiente')->index();
            $table->text('notas')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('customer_id');
            $table->index('branch_id');
            $table->index('fecha_fin');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memberships');
    }
};
