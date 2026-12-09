<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Guest sessions are recorded without a membership: the attendance
        // still requires a customer (the shared "Cliente Sesión" placeholder)
        // but membership_id becomes optional.
        Schema::table('attendances', function (Blueprint $table) {
            $table->foreignId('membership_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::statement('DELETE FROM attendances WHERE membership_id IS NULL');

        Schema::table('attendances', function (Blueprint $table) {
            $table->foreignId('membership_id')->nullable(false)->change();
        });
    }
};
