<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ojt_policy_id')->constrained('ojt_policies')->restrictOnDelete();
            $table->date('attendance_date');
            $table->timestamp('time_in_at');
            $table->timestamp('time_out_at')->nullable();
            $table->string('status', 12)->default('open');
            $table->unsignedInteger('gross_minutes')->nullable();
            $table->unsignedInteger('break_minutes')->default(0);
            $table->unsignedInteger('net_minutes')->nullable();
            $table->unsignedInteger('rendered_minutes')->nullable();
            $table->unsignedInteger('regular_minutes')->nullable();
            $table->unsignedInteger('overtime_minutes')->nullable();
            $table->boolean('is_late')->default(false);
            $table->boolean('is_self_corrected')->default(false);
            $table->string('verification_status', 12)->default('unverified');
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'attendance_date']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
    }
};
