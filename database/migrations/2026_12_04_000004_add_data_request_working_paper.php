<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_request_packages', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
        });
        Schema::create('data_request_package_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('data_request_packages')->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_required');
            $table->text('description')->nullable();
        });
        Schema::table('client_requirement_groups', function (Blueprint $table) {
            $table->foreignId('working_paper_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->date('requested_at')->nullable();
            $table->date('kpp_due_date')->nullable();
        });
        Schema::table('client_document_requirements', function (Blueprint $table) {
            $table->foreignId('package_item_id')->nullable()->constrained('data_request_package_items')->nullOnDelete();
            $table->unique(['group_id', 'package_item_id'], 'req_group_package_item');
            $table->string('receipt_status', 20)->nullable();
            $table->date('received_at')->nullable();
        });
        Schema::create('wp_request_letters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requirement_group_id')->constrained('client_requirement_groups')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('letter_number');
            $table->date('letter_date');
            $table->string('external_url', 2048)->nullable();
            $table->timestamps();
        });

        DB::transaction(function () {
            $packages = json_decode(file_get_contents(database_path('data/working-paper-request-packages.json')), true, flags: JSON_THROW_ON_ERROR);
            foreach ($packages as $package) {
                $id = DB::table('data_request_packages')->insertGetId(['code' => $package['code'], 'name' => $package['name']]);
                foreach ($package['items'] as $item) {
                    DB::table('data_request_package_items')->insert(['package_id' => $id] + $item);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wp_request_letters');
        Schema::table('client_document_requirements', function (Blueprint $table) {
            $table->dropForeign(['package_item_id']);
            $table->dropUnique('req_group_package_item');
            $table->dropColumn(['package_item_id', 'receipt_status', 'received_at']);
        });
        Schema::table('client_requirement_groups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('working_paper_id');
            $table->dropColumn(['requested_at', 'kpp_due_date']);
        });
        Schema::dropIfExists('data_request_package_items');
        Schema::dropIfExists('data_request_packages');
    }
};
