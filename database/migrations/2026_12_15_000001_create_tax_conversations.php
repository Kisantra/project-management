<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('scope', 80);
            $table->json('project_map');
            $table->text('title');
            $table->boolean('pinned')->default(false);
            $table->boolean('archived')->default(false);
            $table->unsignedInteger('version')->default(0);
            $table->timestamps();
            $table->index(['user_id', 'workspace_id', 'updated_at']);
        });
        Schema::create('tax_chat_turns', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('conversation_id')->constrained('tax_conversations')->cascadeOnDelete();
            $table->longText('question');
            $table->longText('answer');
            $table->longText('sources');
            $table->string('model');
            $table->timestamps();
            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_chat_turns');
        Schema::dropIfExists('tax_conversations');
    }
};
