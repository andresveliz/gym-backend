<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_session_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
            $table->string('tipo_movimiento', 20);
            // Signed: credit/debit store positive values; adjustments store
            // +N (increase) or -N (decrease).
            $table->integer('cantidad');
            $table->text('descripcion')->nullable();
            $table->foreignId('creado_por')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('membership_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_session_movements');
    }
};
