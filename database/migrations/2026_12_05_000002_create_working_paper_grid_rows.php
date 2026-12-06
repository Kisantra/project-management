<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wp_grid_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('working_paper_id')->constrained()->cascadeOnDelete();
            $table->string('section', 32);
            $table->string('row_key', 32)->nullable();
            $table->unsignedInteger('sort');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('cells');
            $table->unique(['working_paper_id', 'section', 'row_key']);
        });
    }

    public function down(): void
    {
        DB::table('working_papers')->whereIn('type', ['financial_statements', 'inventory_test', 'cash_test'])->delete();
        Schema::dropIfExists('wp_grid_rows');
    }
};
