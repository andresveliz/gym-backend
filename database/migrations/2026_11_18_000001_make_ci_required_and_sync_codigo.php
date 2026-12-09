<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('customer_code_sequences');

        // The CI becomes the customer identifier: codigo is now a copy of ci.
        DB::statement('UPDATE customers SET ci = codigo WHERE ci IS NULL');
        DB::statement('UPDATE customers SET codigo = ci WHERE codigo <> ci');

        Schema::table('customers', function (Blueprint $table) {
            $table->string('ci', 30)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('ci', 30)->nullable()->change();
        });
    }
};
