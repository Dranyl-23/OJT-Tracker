<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ojt_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('code', 40)->nullable();
            $table->string('company', 160)->nullable();
            $table->string('supervisor_name', 160)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'archived_at']);
            $table->index(['user_id', 'is_active']);
        });

        Schema::table('ojt_policies', function (Blueprint $table) {
            $table->foreignId('ojt_term_id')->nullable()->after('user_id')->constrained('ojt_terms')->cascadeOnDelete();
            $table->index(['ojt_term_id', 'version']);
        });

        Schema::table('attendance_records', function (Blueprint $table) {
            $table->foreignId('ojt_term_id')->nullable()->after('user_id')->constrained('ojt_terms')->cascadeOnDelete();
            $table->index(['user_id', 'ojt_term_id', 'attendance_date'], 'att_user_term_date_idx');
        });

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->foreignId('ojt_term_id')->nullable()->after('user_id')->constrained('ojt_terms')->cascadeOnDelete();
            $table->index(['user_id', 'ojt_term_id', 'log_date'], 'act_user_term_date_idx');
        });

        Schema::create('calendar_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ojt_term_id')->constrained('ojt_terms')->cascadeOnDelete();
            $table->date('override_date');
            $table->string('type', 20);
            $table->string('label', 120);
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['ojt_term_id', 'override_date']);
            $table->index(['user_id', 'ojt_term_id', 'override_date'], 'cal_override_user_term_date_idx');
        });

        // Backfill existing users and records into an initial active term so upgrades are seamless.
        $now = now('UTC');
        $userIds = DB::table('users')->pluck('id');

        foreach ($userIds as $userId) {
            $termId = DB::table('ojt_terms')->where('user_id', $userId)->value('id');

            if (! $termId) {
                $profile = DB::table('student_profiles')
                    ->where('user_id', $userId)
                    ->first(['company', 'supervisor_name']);

                $termId = DB::table('ojt_terms')->insertGetId([
                    'user_id' => $userId,
                    'name' => 'OJT Term 1',
                    'code' => 'TERM-1',
                    'company' => $profile?->company,
                    'supervisor_name' => $profile?->supervisor_name,
                    'is_active' => true,
                    'archived_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('ojt_policies')
                ->where('user_id', $userId)
                ->whereNull('ojt_term_id')
                ->update(['ojt_term_id' => $termId]);

            DB::table('attendance_records')
                ->where('user_id', $userId)
                ->whereNull('ojt_term_id')
                ->update(['ojt_term_id' => $termId]);

            DB::table('activity_logs')
                ->where('user_id', $userId)
                ->whereNull('ojt_term_id')
                ->update(['ojt_term_id' => $termId]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_overrides');

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropIndex('act_user_term_date_idx');
            $table->dropConstrainedForeignId('ojt_term_id');
        });

        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropIndex('att_user_term_date_idx');
            $table->dropConstrainedForeignId('ojt_term_id');
        });

        Schema::table('ojt_policies', function (Blueprint $table) {
            $table->dropIndex(['ojt_term_id', 'version']);
            $table->dropConstrainedForeignId('ojt_term_id');
        });

        Schema::dropIfExists('ojt_terms');
    }
};
