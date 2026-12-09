<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registro_branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('codigo', 10)->unique();
            $table->string('nombres', 100);
            $table->string('apellidos', 100);
            $table->string('ci', 30)->nullable()->unique();
            $table->string('celular', 20)->index();
            $table->date('fecha_nacimiento')->nullable();
            $table->string('genero', 20)->nullable();
            $table->string('fotografia', 500)->nullable();
            $table->text('notas')->nullable();
            $table->string('estado', 20)->default('active')->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['registro_branch_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
