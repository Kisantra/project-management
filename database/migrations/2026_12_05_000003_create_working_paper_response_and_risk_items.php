<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wp_issue_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('working_paper_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_issue_id')->constrained()->cascadeOnDelete();
            $table->string('stance', 24)->default('under_review');
            $table->decimal('accepted_amount', 18, 2)->nullable();
            $table->text('legal_basis')->nullable();
            $table->text('argument')->nullable();
            $table->text('internal_note')->nullable();
            $table->unique(['working_paper_id', 'case_issue_id']);
        });
        Schema::create('wp_risk_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('working_paper_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_issue_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title')->nullable();
            $table->decimal('potential_principal', 18, 2)->nullable();
            $table->decimal('potential_penalty', 18, 2)->nullable();
            $table->string('survival_chance', 16)->nullable();
            $table->string('recommendation', 24)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wp_risk_items');
        Schema::dropIfExists('wp_issue_responses');
    }
};
