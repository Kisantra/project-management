<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_interest_rates', function (Blueprint $table) {
            $table->id();
            $table->date('month_start');
            $table->string('legal_basis', 32);
            $table->decimal('monthly_rate', 7, 4);
            $table->string('reference');
            $table->string('source_url');
            $table->unique(['month_start', 'legal_basis']);
        });
        foreach (['pasal_8_2' => '0.97', 'pasal_8_2a' => '0.97', 'pasal_13_2' => '1.80'] as $basis => $rate) {
            DB::table('tax_interest_rates')->insert([
                'month_start' => '2024-01-01', 'legal_basis' => $basis, 'monthly_rate' => $rate,
                'reference' => 'KMK 54/KM.10/2023', 'source_url' => 'https://fiskal.kemenkeu.go.id/files/bunga/file/1703954529_kmk_bunga_januari.pdf',
            ]);
        }
        Schema::create('wp_penalty_scenarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('working_paper_id')->constrained()->cascadeOnDelete();
            $table->string('name', 180);
            $table->string('legal_basis', 32);
            $table->string('tax_period', 7);
            $table->decimal('principal', 18, 2);
            $table->date('basis_date');
            $table->date('assumed_end_date');
            $table->foreignId('interest_rate_id')->nullable()->constrained('tax_interest_rates')->restrictOnDelete();
            $table->decimal('monthly_rate', 7, 4);
        });
    }

    public function down(): void
    {
        DB::table('working_papers')->where('type', 'penalty')->delete();
        Schema::dropIfExists('wp_penalty_scenarios');
        Schema::dropIfExists('tax_interest_rates');
    }
};
