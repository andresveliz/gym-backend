<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('membership_id')->constrained('memberships')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();

            $table->dateTime('asistencia');
            $table->string('tipo_asistencia', 20); // teclado | manual

            $table->boolean('session_consumida')->default(false);
            $table->foreignId('session_movement_id')->nullable()->constrained('membership_session_movements')->nullOnDelete();

            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notas')->nullable();

            // Technical retry protection: one unique operation per key.
            // NULL means "no key" (manual entries without idempotency) and
            // is allowed multiple times on both MariaDB and SQLite.
            $table->string('idempotency_key', 100)->nullable()->unique();

            $table->timestamps();

            // Historical record: no soft deletes, no edit/delete endpoints.
            $table->index(['customer_id', 'asistencia']);
            $table->index(['membership_id', 'asistencia']);
            $table->index(['branch_id', 'asistencia']);
            $table->index('asistencia');
            $table->index('registrado_por');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
