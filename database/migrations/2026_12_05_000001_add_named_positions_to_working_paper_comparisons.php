<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE wp_comparison_rows
            MODIFY month TINYINT UNSIGNED NULL,
            ADD section VARCHAR(32) NOT NULL DEFAULT 'equalization',
            ADD label VARCHAR(255) NULL");
    }

    public function down(): void
    {
        DB::table('working_papers')->where('type', 'spt_fs_reconciliation')->delete();
        DB::statement('ALTER TABLE wp_comparison_rows
            MODIFY month TINYINT UNSIGNED NOT NULL,
            DROP COLUMN section, DROP COLUMN label');
    }
};
