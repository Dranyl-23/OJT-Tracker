<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ojt_policies', function (Blueprint $table) {
            $table->unsignedInteger('prior_rendered_minutes')->default(0)->after('required_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('ojt_policies', function (Blueprint $table) {
            $table->dropColumn('prior_rendered_minutes');
        });
    }
};
