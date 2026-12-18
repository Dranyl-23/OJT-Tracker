<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ojt_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('required_minutes');
            $table->date('start_date');
            $table->date('target_end_date')->nullable();
            $table->json('workdays');
            $table->time('shift_start')->nullable();
            $table->time('shift_end')->nullable();
            $table->string('timezone', 64)->default('Asia/Manila');
            $table->string('break_policy', 10)->default('fixed');
            $table->unsignedInteger('fixed_break_minutes')->default(60);
            $table->boolean('breaks_deductible')->default(true);
            $table->unsignedInteger('grace_minutes')->default(0);
            $table->string('rounding_mode', 10)->default('none');
            $table->unsignedInteger('rounding_increment_minutes')->default(15);
            $table->unsignedInteger('daily_regular_minutes')->default(480);
            $table->boolean('overtime_enabled')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ojt_policies');
    }
};
