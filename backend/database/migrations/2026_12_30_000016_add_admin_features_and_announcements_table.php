<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_reviews', function (Blueprint $table) {
            $table->boolean('is_featured')->default(false)->after('status');
            $table->string('admin_notes', 500)->nullable()->after('is_featured');
            $table->index(['status', 'is_featured', 'moderated_at']);
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 120);
            $table->string('body', 600);
            $table->string('tone', 16)->default('info');
            $table->string('audience', 16)->default('authenticated');
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcements');

        Schema::table('user_reviews', function (Blueprint $table) {
            $table->dropIndex(['status', 'is_featured', 'moderated_at']);
            $table->dropColumn(['is_featured', 'admin_notes']);
        });
    }
};
