<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wp_comparison_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('working_paper_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('month');
            $table->decimal('amount_a', 18, 2)->nullable();
            $table->decimal('amount_b', 18, 2)->nullable();
            $table->string('source_a')->nullable();
            $table->string('source_b')->nullable();
            $table->text('note')->nullable();
            $table->unique(['working_paper_id', 'month']);
        });
        Schema::create('wp_comparison_breakdowns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comparison_row_id')->constrained('wp_comparison_rows')->cascadeOnDelete();
            $table->string('cause', 32);
            $table->decimal('amount', 18, 2);
            $table->text('note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wp_comparison_breakdowns');
        Schema::dropIfExists('wp_comparison_rows');
    }
};
