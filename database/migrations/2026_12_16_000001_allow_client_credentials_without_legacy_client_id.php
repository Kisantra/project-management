<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The edit form associates a new credential through clients.credential_id.
        // Older installations also have the reverse foreign key.
        if (Schema::hasColumn('client_credentials', 'client_id')) {
            Schema::table('client_credentials', function (Blueprint $table) {
                $table->foreignId('client_id')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('client_credentials', 'client_id')) {
            return;
        }

        if (DB::table('client_credentials')->whereNull('client_id')->exists()) {
            throw new RuntimeException('Tautkan kredensial ke client_id lama sebelum mengembalikan batasan NOT NULL.');
        }

        Schema::table('client_credentials', function (Blueprint $table) {
            $table->foreignId('client_id')->nullable(false)->change();
        });
    }
};
