<?php

namespace Tests\Feature\Projects;

use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Models\Bupot;
use App\Models\CaseEvidence;
use App\Models\Client;
use App\Models\IncomeTax;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\TaxReport;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\Projects\CoretaxPaper;
use App\Services\Projects\CoretaxReportImport;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CoretaxWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    private WorkingPaper $paper;

    private Testable $sheet;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null']);
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->enterFixtureWorkspace($user);
        $this->actingAs($user);
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien uji', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create(['department_id' => $this->workspaceFixture()->department_id, 'client_id' => $client->id, 'status' => 'analysis', 'type' => 'single',
            'name' => 'Pengujian C', 'due_date' => now()->addWeek()]));
        $this->sheet = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'C'])
            ->assertSee('Buat lembar C-1')->call('createPaper')->set('form.tax_year', 2023)->call('saveCoretax')->assertHasNoErrors()
            ->assertSee('0 dari 5 kelompok data terisi');
        $this->paper = $this->project->workingPapers()->where('index_code', 'C-1')->sole();
        $this->assertSame(2023, (int) $this->paper->tax_year);
    }

    public function test_nullable_comparisons_zero_and_offsetting_months_remain_distinct(): void
    {
        $this->sheet->call('submit')->assertHasErrors('paper')->call('selectCoretax', 'output_vat')
            ->assertSee('Ambil dari laporan')->assertDontSee('Isi masa')->assertDontSee('Isi Januari')
            ->call('editCoretax', 'import')->assertSee('Tambahkan laporan di Tax Report')->call('dismiss');
        $january = $this->paper->coretaxMonths()->create(['stream' => 'output_vat', 'month' => 1,
            'base_amount' => '123456.78', 'tax_amount' => 0, 'source_label' => 'Arsip Januari']);
        $february = $this->paper->coretaxMonths()->create(['stream' => 'output_vat', 'month' => 2, 'base_amount' => 0]);
        $this->sheet->call('editCoretax', 'comparison', $january->id)->assertSee('Belum diuji')
            ->assertSee('Pembanding SPT · Januari 2023')->assertSet('form.reported_base', null)
            ->assertDontSeeHtml('id="form.base_amount"')->set('form.reported_base', '123.456,68')
            ->set('form.reported_tax', '0')->set('form.note', 'Pembulatan')->set('form.base_amount', '1')
            ->set('form.month', 12)->call('saveCoretax')->assertHasNoErrors()
            ->call('editCoretax', 'comparison', $february->id)->set('form.reported_base', '0,10')->call('saveCoretax')
            ->assertHasNoErrors()->call('selectCoretax', 'checks')->assertSee('2 baris berselisih');
        $january->refresh();
        $this->assertSame('123456.78', $january->base_amount);
        $this->assertSame(1, $january->month);
        $this->assertSame('Arsip Januari', $january->source_label);
        $this->assertSame('Pembulatan', $january->note);
        $data = CoretaxPaper::contents($this->paper);
        $this->assertSame('0.00', $data['checks']['DPP keluaran']['net']);
        $this->assertSame(2, $data['checks']['DPP keluaran']['mismatch']);
        $this->assertSame(1, $data['checks']['PPN keluaran']['compared']);
    }

    public function test_transaction_entry_is_unavailable_for_months_and_received_slips(): void
    {
        foreach (['output_vat', 'withholding_received'] as $stream) {
            foreach (['entry', 'comparison'] as $mode) {
                Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'C'])
                    ->call('selectCoretax', $stream)->assertSee('Ambil dari laporan')->assertDontSee('Tambah bupot')
                    ->call('editCoretax', $mode)->assertForbidden();
            }
        }
        $this->assertSame(0, $this->paper->coretaxMonths()->count());
        $this->assertSame(0, $this->paper->withholdingSlips()->count());
    }

    public function test_review_freezes_slips_checks_sources_and_their_files(): void
    {
        Storage::fake('local');
        $file = CaseEvidence::create(['project_id' => $this->project->id, 'index_code' => 'B-1', 'name' => 'Ekspor', 'origin' => 'office', 'file_path' => 'export.txt']);
        Storage::disk('local')->put('export.txt', 'original');
        $this->sheet->call('selectCoretax', 'withholding_received');
        foreach ([null, '123', '123'] as $number) {
            $this->paper->withholdingSlips()->create(['month' => 12, 'tax_type' => 'PPh 23', 'slip_number' => $number,
                'withholder_name' => 'Pemotong', 'withholder_npwp' => $number ? 'NPWP' : null,
                'rate' => '2.5', 'tax_amount' => '1000.25']);
        }
        $this->sheet->call('editCoretax', 'source')->set('form.source_label', 'Ekspor uji')->set('form.as_of_date', '2026-09-10')
            ->set('form.case_evidence_id', $file->id)->call('saveCoretax')->assertHasNoErrors()->call('submit')->assertHasNoErrors();
        $rev = $this->paper->revisions()->sole();
        $this->assertSame(1, $rev->snapshot['missing']);
        $this->assertCount(1, $rev->snapshot['duplicate']);
        $this->assertSame('3000.75', $rev->snapshot['totals']['withholding_received']['tax_amount']);
        Storage::disk('local')->put('export.txt', 'new');
        $this->assertSame('original', Storage::disk('local')->get($rev->snapshot['items'][0]['archive']['path']));
        $this->sheet->call('review')->call('review')->call('revise')->call('editCoretax', 'remove', $this->paper->withholdingSlips()->first()->id)
            ->call('saveCoretax')->assertHasNoErrors()->call('showRevision', $rev->id)->assertSee('3.000,75')
            ->call('download', $file->id)->assertFileDownloaded('Ekspor.txt')->call('editCoretax', 'source')->assertForbidden();
    }

    public function test_report_copy_scopes_client_and_period_and_preserves_comparison_inputs(): void
    {
        $report = TaxReport::withoutEvents(fn () => TaxReport::forceCreate(['client_id' => $this->project->client_id, 'month' => 'December', 'year' => 2023]));
        $this->paper->coretaxMonths()->create(['stream' => 'input_vat', 'month' => 12, 'reported_tax' => '10.11']);
        foreach ([['01001', 100, 11], ['07002', 200, 22]] as [$number,$base,$tax]) {
            Invoice::withoutEvents(fn () => Invoice::forceCreate(['invoice_number' => $number, 'tax_report_id' => $report->id,
                'invoice_date' => '2023-12-01', 'client_type' => 'Swasta', 'has_ppn' => true, 'is_business_related' => 1,
                'type' => 'Faktur Masuk', 'company_name' => 'Penjual', 'npwp' => 'XX1', 'ppn_percentage' => '11', 'dpp' => $base, 'ppn' => $tax]));
        }
        $this->sheet->call('selectCoretax', 'input_vat')->call('editCoretax', 'import')->set('form.report_id', $report->id)->call('saveCoretax')->assertHasNoErrors()
            ->assertSee('1 baris disalin')->call('editCoretax', 'import')->set('form.report_id', $report->id)->call('saveCoretax')->assertSee('Tidak ada transaksi baru');
        $row = $this->paper->coretaxMonths()->sole();
        $this->assertEquals(2, $row->doc_count);
        $this->assertEquals('33.00', $row->tax_amount);
        $this->assertEquals('11.00', $row->creditable_amount);
        $this->assertEquals('10.11', $row->reported_tax);
        $this->assertSame(1, $this->paper->fresh()->lock_version);
        Invoice::withoutEvents(function () use ($report) {
            $original = $report->invoices()->firstOrFail()->replicate();
            $original->forceFill(['type' => 'Faktur Keluaran', 'invoice_number' => '01003', 'dpp' => 1000, 'ppn' => 110])->save();
            $revision = $original->replicate();
            $revision->forceFill(['invoice_number' => '01003-R', 'is_revision' => true, 'original_invoice_id' => $original->id,
                'revision_number' => 1, 'dpp' => 1500, 'ppn' => 165])->save();
            $excluded = $original->replicate();
            $excluded->forceFill(['invoice_number' => '07004'])->save();
        });
        $this->assertSame(1, CoretaxReportImport::copy($this->paper, 'output_vat', $report->id));
        $output = $this->paper->coretaxMonths()->where('stream', 'output_vat')->sole();
        $this->assertEquals(2, $output->doc_count);
        $this->assertSame('1500.00', $output->base_amount);
        $this->assertSame('165.00', $output->tax_amount);
        $this->assertNull($output->reported_tax);
        foreach (['Bupot Keluaran', 'Bupot Masukan'] as $direction) {
            Bupot::withoutEvents(fn () => Bupot::forceCreate(['tax_report_id' => $report->id, 'bupot_type' => $direction, 'tax_period' => 'November', 'pph_type' => 'PPh 23', 'bupot_percentage' => '2',
                'company_name' => 'Pembayar', 'npwp' => '123', 'dpp' => 100, 'bupot_amount' => 2, 'file_path' => 'bp.pdf']));
        }
        $this->assertSame(1, CoretaxReportImport::copy($this->paper, 'withholding_issued', $report->id));
        $this->assertSame(1, CoretaxReportImport::copy($this->paper, 'withholding_received', $report->id));
        $this->assertSame(0, CoretaxReportImport::copy($this->paper, 'withholding_received', $report->id));
        $this->assertSame(11, $this->paper->withholdingSlips()->sole()->month);
        foreach ([['Pasal 21', 'NORMAL'], ['Pasal 21', 'NORMAL'], ['Pasal 21', 'PEMBATALAN'], ['Pasal 23', 'NORMAL']] as [$type,$status]) {
            IncomeTax::withoutEvents(fn () => IncomeTax::forceCreate(['tax_report_id' => $report->id, 'jenis_pajak' => $type, 'npwp' => '123',
                'nama' => 'Penerima', 'status' => $status, 'nomor_pemotongan' => uniqid(), 'dasar_pengenaan_pajak' => 100, 'pajak_penghasilan' => 2]));
        }
        $this->assertSame(1, CoretaxReportImport::copy($this->paper, 'pph21', $report->id));
        $wages = $this->paper->coretaxMonths()->where('stream', 'pph21')->sole();
        $this->assertEquals(1, $wages->doc_count);
        $this->assertEquals('4.00', $wages->tax_amount);
        $other = Client::withoutEvents(fn () => Client::create(['name' => 'Klien lain']));
        foreach ([[$other->id, 2023], [$this->project->client_id, 2024]] as [$client,$year]) {
            $wrong = TaxReport::withoutEvents(fn () => TaxReport::forceCreate(['client_id' => $client, 'month' => 'December', 'year' => $year]));
            $this->assertFalse(CoretaxReportImport::reports($this->paper)->whereKey($wrong->id)->exists());
        }
    }
}
