<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Guest session payments are not tied to a membership; they are
        // linked to the attendance they pay for (one payment per attendance).
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('membership_id')->nullable()->change();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('attendance_id')
                ->nullable()
                ->unique()
                ->constrained('attendances')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['attendance_id']);
            $table->dropForeign(['attendance_id']);
            $table->dropColumn('attendance_id');
        });

        DB::statement('DELETE FROM payments WHERE membership_id IS NULL');

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('membership_id')->nullable(false)->change();
        });
    }
};
