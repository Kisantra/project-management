<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_events', fn (Blueprint $table) => $table->boolean('project_linked')->default(false));
        DB::table('calendar_events')->whereNotNull('project_id')->update(['project_linked' => true]);
    }

    public function down(): void
    {
        Schema::table('calendar_events', fn (Blueprint $table) => $table->dropColumn('project_linked'));
    }
};
