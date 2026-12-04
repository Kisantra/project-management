<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wp_linked_request_groups', function (Blueprint $table) {
            $table->foreignId('working_paper_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->constrained('client_requirement_groups')->cascadeOnDelete();
            $table->primary(['working_paper_id', 'group_id']);
        });
        Schema::create('wp_linked_requirements', function (Blueprint $table) {
            $table->foreignId('working_paper_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requirement_id')->constrained('client_document_requirements')->cascadeOnDelete();
            $table->primary(['working_paper_id', 'requirement_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wp_linked_requirements');
        Schema::dropIfExists('wp_linked_request_groups');
    }
};
