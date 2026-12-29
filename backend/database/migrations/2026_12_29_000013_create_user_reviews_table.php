<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->string('headline', 120)->nullable();
            $table->string('body', 600);
            $table->string('display_name', 80);
            $table->string('display_context', 120)->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamp('moderated_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'moderated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_reviews');
    }
};
