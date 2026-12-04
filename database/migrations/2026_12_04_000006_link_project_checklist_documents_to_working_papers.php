<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wp_linked_project_documents', function (Blueprint $table) {
            $table->foreignId('working_paper_id')->constrained()->cascadeOnDelete();
            $table->foreignId('required_document_id')->constrained()->cascadeOnDelete();
            $table->primary(['working_paper_id', 'required_document_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wp_linked_project_documents');
    }
};
