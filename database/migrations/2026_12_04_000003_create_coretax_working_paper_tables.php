<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wp_coretax_monthly', function (Blueprint $table) {
            $table->id();
            $table->foreignId('working_paper_id')->constrained()->cascadeOnDelete();
            $table->string('stream', 32);
            $table->unsignedTinyInteger('month');
            $table->string('tax_type', 40)->default('');
            $table->unsignedInteger('doc_count')->nullable();
            foreach (['base_amount', 'tax_amount', 'creditable_amount', 'reported_base', 'reported_tax'] as $column) {
                $table->decimal($column, 18, 2)->nullable();
            }
            $table->string('source_label')->nullable();
            $table->text('note')->nullable();
            $table->unique(['working_paper_id', 'stream', 'tax_type', 'month'], 'wp_ct_month_unique');
        });
        Schema::create('wp_withholding_slips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('working_paper_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('month');
            $table->string('tax_type', 40);
            $table->string('slip_number')->nullable();
            $table->string('withholder_name');
            $table->string('withholder_npwp', 80)->nullable();
            $table->decimal('base_amount', 18, 2)->nullable();
            $table->decimal('rate', 7, 4)->nullable();
            $table->decimal('tax_amount', 18, 2)->nullable();
            $table->foreignId('bupot_id')->nullable()->constrained('bupots')->nullOnDelete();
            $table->string('source_label')->nullable();
            $table->unique(['working_paper_id', 'bupot_id']);
        });
        Schema::create('wp_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('working_paper_id')->constrained()->cascadeOnDelete();
            $table->string('stream', 48);
            $table->string('method', 16);
            $table->string('source_label');
            $table->date('as_of_date');
            $table->foreignId('case_evidence_id')->nullable()->constrained('case_evidence')->nullOnDelete();
            $table->unique(['working_paper_id', 'stream']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wp_sources');
        Schema::dropIfExists('wp_withholding_slips');
        Schema::dropIfExists('wp_coretax_monthly');
    }
};
