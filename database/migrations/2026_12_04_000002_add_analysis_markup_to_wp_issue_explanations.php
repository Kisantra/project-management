<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wp_issue_explanations', function (Blueprint $table) {
            $table->json('analysis_markup')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('wp_issue_explanations', function (Blueprint $table) {
            $table->dropColumn('analysis_markup');
        });
    }
};
