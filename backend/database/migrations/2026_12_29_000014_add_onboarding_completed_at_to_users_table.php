<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('onboarding_completed_at')->nullable()->after('open_session_reminder_minutes');
        });

        // Mark existing accounts that already have duty sessions or customized policies as onboarded
        // so active users are never interrupted by the first-time setup wizard.
        $now = now();
        $activeUserIds = DB::table('attendance_records')
            ->select('user_id')
            ->distinct()
            ->pluck('user_id')
            ->merge(
                DB::table('ojt_policies')
                    ->where('version', '>', 1)
                    ->select('user_id')
                    ->distinct()
                    ->pluck('user_id'),
            )
            ->unique()
            ->values();

        if ($activeUserIds->isNotEmpty()) {
            DB::table('users')
                ->whereIn('id', $activeUserIds->all())
                ->whereNull('onboarding_completed_at')
                ->update(['onboarding_completed_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('onboarding_completed_at');
        });
    }
};
