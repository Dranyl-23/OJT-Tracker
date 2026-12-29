<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dtr_verification_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ojt_term_id')->nullable()->constrained('ojt_terms')->nullOnDelete();
            $table->string('reference_code', 24)->unique();
            $table->string('token_hash', 64)->unique();
            $table->date('from_date');
            $table->date('to_date');
            $table->string('expected_supervisor_name', 120)->nullable();
            $table->string('expected_supervisor_email', 190)->nullable();
            $table->json('record_ids');
            $table->string('snapshot_hash', 64);
            $table->unsignedInteger('sessions_count');
            $table->unsignedInteger('rendered_minutes');
            $table->string('status', 16)->default('pending');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('reviewer_name', 120)->nullable();
            $table->string('reviewer_title', 120)->nullable();
            $table->string('reviewer_email', 190)->nullable();
            $table->string('reviewer_remarks', 1000)->nullable();
            $table->string('reviewer_ip', 45)->nullable();
            $table->string('reviewer_user_agent', 255)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'ojt_term_id', 'status']);
            $table->index(['user_id', 'from_date', 'to_date']);
            $table->index(['status', 'expires_at']);
        });

        Schema::table('attendance_records', function (Blueprint $table) {
            $table->timestamp('verified_at')->nullable()->after('verification_status');
            $table->foreignId('dtr_verification_request_id')
                ->nullable()
                ->after('verified_at')
                ->constrained('dtr_verification_requests')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dtr_verification_request_id');
            $table->dropColumn('verified_at');
        });

        Schema::dropIfExists('dtr_verification_requests');
    }
};
