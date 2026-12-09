<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            // One payment per membership, enforced by the database itself:
            // a second payment for the same membership can never be inserted.
            $table->foreignId('membership_id')->unique()->constrained('memberships')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();

            $table->decimal('importe', 10, 2);
            $table->string('metodo_pago', 20); // efectivo | transferencia
            $table->string('referencia', 100)->nullable();
            $table->text('observaciones')->nullable();

            $table->dateTime('fecha_pago');
            $table->foreignId('recibido_por')->constrained('users')->restrictOnDelete();

            $table->timestamps();

            // Financial record: no soft deletes, no edit/delete endpoints.
            $table->index('branch_id');
            $table->index('fecha_pago');
            $table->index('metodo_pago');
            $table->index('recibido_por');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
