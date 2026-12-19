<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('open_session_reminder_enabled')->default(true)->after('avatar_updated_at');
            $table->unsignedSmallInteger('open_session_reminder_minutes')->default(30)->after('open_session_reminder_enabled');
        });

        Schema::table('attendance_records', function (Blueprint $table) {
            $table->timestamp('reminder_sent_at')->nullable()->after('remarks');
            $table->index(['status', 'reminder_sent_at'], 'att_status_reminder_idx');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropIndex('att_status_reminder_idx');
            $table->dropColumn('reminder_sent_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['open_session_reminder_enabled', 'open_session_reminder_minutes']);
        });
    }
};
