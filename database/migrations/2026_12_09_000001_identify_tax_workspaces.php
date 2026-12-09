<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $names = ['tax_audit' => ['Tax Audit'], 'tax_compliance' => ['Tax Compliance', 'Tax Complience']];
        $matches = [];
        foreach ($names as $key => $aliases) {
            $ids = DB::table('departments')->whereIn(DB::raw('LOWER(TRIM(name))'), array_map('strtolower', $aliases))->pluck('id');
            if ($ids->count() > 1) {
                throw new RuntimeException('Ada beberapa departemen untuk '.$aliases[0].'. Periksa pemetaan anggota dan proyek sebelum migrasi.');
            }
            $matches[$key] = $ids->first();
        }

        Schema::table('departments', fn (Blueprint $table) => $table->string('workspace_key', 32)->nullable()->unique());
        DB::transaction(function () use ($names, $matches) {
            foreach ($names as $key => $aliases) {
                if ($matches[$key] !== null) {
                    DB::table('departments')->where('id', $matches[$key])->update(['workspace_key' => $key]);
                } else {
                    DB::table('departments')->insert([
                        'workspace_key' => $key, 'name' => $aliases[0], 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropUnique(['workspace_key']);
            $table->dropColumn('workspace_key');
        });
    }
};
