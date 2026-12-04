<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('working_papers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_step_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type');
            $table->string('index_code', 24);
            $table->string('title');
            $table->unsignedSmallInteger('tax_year');
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status')->default('draft');
            $table->unsignedInteger('revision_number')->default(1);
            $table->unsignedInteger('lock_version')->default(0);
            foreach (['objective', 'procedures', 'data_sources', 'conclusion'] as $field) {
                $table->text($field)->nullable();
            }
            $table->json('content')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'index_code']);
        });
        Schema::create('case_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('title');
            $table->text('djp_question')->nullable();
            $table->string('amount_type');
            $table->decimal('disputed_amount', 18, 2)->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'number']);
        });
        Schema::create('wp_issue_explanations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('working_paper_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_issue_id')->constrained()->cascadeOnDelete();
            foreach (['facts', 'source_note', 'assumptions', 'client_explanation', 'preliminary_conclusion', 'client_needs'] as $field) {
                $table->text($field)->nullable();
            }
            $table->json('supporting_table')->nullable();
            $table->timestamps();
            $table->unique(['working_paper_id', 'case_issue_id'], 'wp_explanation_issue_unique');
        });
        Schema::create('case_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('index_code', 24);
            $table->string('name');
            $table->string('origin', 24);
            $table->unsignedInteger('pages')->nullable();
            $table->text('proves')->nullable();
            $table->foreignId('client_document_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('submitted_document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('file_path')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'index_code']);
        });
        Schema::create('case_evidence_issue', function (Blueprint $table) {
            $table->foreignId('case_evidence_id')->constrained('case_evidence')->cascadeOnDelete();
            $table->foreignId('case_issue_id')->constrained()->cascadeOnDelete();
            $table->primary(['case_evidence_id', 'case_issue_id']);
        });
        Schema::create('working_paper_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('working_paper_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision_number');
            $table->json('snapshot');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at');
            $table->unique(['working_paper_id', 'revision_number'], 'wp_revision_unique');
        });
        Schema::create('working_paper_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('working_paper_revision_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('step_number');
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->text('note')->nullable();
            $table->timestamp('acted_at');
            $table->unique(['working_paper_revision_id', 'step_number'], 'wp_review_step_unique');
        });
    }

    public function down(): void
    {
        foreach (['working_paper_reviews', 'working_paper_revisions', 'case_evidence_issue', 'case_evidence', 'wp_issue_explanations', 'case_issues', 'working_papers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
