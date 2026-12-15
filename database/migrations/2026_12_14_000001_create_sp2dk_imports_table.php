<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sp2dk_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('ready');
            $table->unsignedSmallInteger('pages');
            $table->char('sha256', 64);
            $table->char('version', 64);
            $table->char('number_hash', 64)->nullable();
            $table->longText('result')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
            $table->index(['project_id', 'sha256']);
            $table->unique(['project_id', 'number_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sp2dk_imports');
    }
};
