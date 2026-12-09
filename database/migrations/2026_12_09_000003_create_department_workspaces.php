<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->unique()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->json('hidden_menus')->nullable();
            $table->timestamps();
        });
        Schema::create('workspace_user', function (Blueprint $table) {
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['workspace_id', 'user_id']);
            $table->index(['user_id', 'workspace_id']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('active_workspace_id')->nullable()->constrained('workspaces')->nullOnDelete();
        });

        DB::transaction(function () {
            foreach (DB::table('departments')->orderBy('id')->get() as $department) {
                $users = DB::table('users')->where('department_id', $department->id)
                    ->whereNotExists(fn ($q) => $q->from('model_has_roles as mr')->join('roles as r', 'r.id', '=', 'mr.role_id')
                        ->whereColumn('mr.model_id', 'users.id')->where('mr.model_type', 'App\\Models\\User')->where('r.name', 'client'));
                if (! $department->workspace_key && ! (clone $users)->exists()
                    && ! DB::table('projects')->where('department_id', $department->id)->exists()) {
                    continue;
                }
                $id = DB::table('workspaces')->insertGetId([
                    'department_id' => $department->id,
                    'name' => $department->workspace_label ?: ($department->workspace_key === 'tax_compliance' ? 'Tax Compliance' : $department->name),
                    'hidden_menus' => $department->workspace_key ? $department->blocked_modules : null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('workspace_user')->insertUsing(['workspace_id', 'user_id'], $users->selectRaw('? as workspace_id, users.id', [$id]));
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('active_workspace_id'));
        Schema::dropIfExists('workspace_user');
        Schema::dropIfExists('workspaces');
    }
};
