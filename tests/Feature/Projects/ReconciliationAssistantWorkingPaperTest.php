<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Jobs\AssistReconciliation;
use App\Livewire\Projects\Components\ReconciliationPanel;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\Projects\EqualizationPaper;
use App\Services\Projects\ReconciliationDraft;
use App\Services\Projects\ReconciliationInput;
use App\Services\Projects\ReconciliationPaper;
use App\Services\Projects\TransactionMatcher;
use App\Services\Projects\WorkingPaperSetup;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class ReconciliationAssistantWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    private User $user;

    private WorkingPaper $monthly;

    private WorkingPaper $annual;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'broadcasting.default' => 'null', 'services.openai.key' => 'test-only',
            'services.openai.working_papers' => true, 'services.openai.model' => 'gpt-6.2-sol',
            'queue.default' => 'sync',
        ]);
        Http::preventStrayRequests();
        Storage::fake('local');
        $this->user = User::factory()->create();
        $this->user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->enterFixtureWorkspace($this->user);
        $this->actingAs($this->user);
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'PT Contoh Niaga', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create([
            'department_id' => $this->workspaceFixture()->department_id, 'client_id' => $client->id, 'name' => 'Rekonsiliasi simulasi',
            'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth(),
        ]));
        $this->monthly = WorkingPaperSetup::initialize($this->project, 'E', 2023, $this->user->id)->refresh();
        $this->annual = WorkingPaperSetup::initialize($this->project, 'K', 2023, $this->user->id)->refresh();
    }

    private function open(?WorkingPaper $paper = null): Testable
    {
        return Livewire::test(ReconciliationPanel::class, ['paperId' => ($paper ?? $this->monthly)->id])->call('open');
    }

    public function test_duplicate_blocks_save_then_months_are_summed_by_each_sources_actual_period(): void
    {
        $p = $this->open()->call('example')->call('compare')->assertSet('step', 'results')
            ->assertSee('Rp27.000.000')->assertSee('Indikasi duplikat')->assertSee('Beda masa')
            ->call('preview')->assertSet('step', 'results')->set('filter', 'duplicate')
            ->assertDontSee('INV-118')->call('toggleRow', '0-7')->assertSet('filter', 'all')
            ->assertSee('Rp15.000.000')->call('downloadCsv')->assertFileDownloaded('rekonsiliasi-E-1-2023.csv')
            ->call('preview')->assertSee('2 masa baru')->call('save')->assertHasErrors('reviewed');
        $this->assertFalse($this->monthly->comparisons()->exists());
        $p->set('reviewed', true)->call('save')->assertDispatched('reconciliation-applied', paperId: $this->monthly->id, count: 2)
            ->assertSet('step', 'closed')->assertSet('batch', null);
        $data = EqualizationPaper::contents($this->monthly->refresh());
        $this->assertSame('85000000.00', $data['rows'][11]['difference']);
        $this->assertSame('-70000000.00', $data['rows'][12]['difference']);
        $this->assertSame('15000000.00', $data['difference']);
        $this->assertStringContainsString('Buku besar.csv', $data['rows'][12]['source_a']);
        $this->assertStringContainsString('INV-118', $data['rows'][11]['note']);
        $this->assertSame([], $data['rows'][12]['breakdowns']);
        Http::assertNothingSent();
    }

    public function test_annual_import_keeps_existing_labels_and_absent_amounts_without_assigning_causes(): void
    {
        $existing = $this->annual->comparisons()->create(['label' => 'beban   ANGKUT', 'section' => ReconciliationPaper::SECTION, 'amount_b' => 12, 'note' => 'lama']);
        $this->open($this->annual)->call('example')->call('compare')->assertSee('Rp45.500.000')
            ->call('preview')->assertSee('4 pos baru')->assertSee('Rp45.500.000')->assertSee('Rp30.000.000')
            ->set('reviewed', true)->call('save')->assertHasNoErrors();
        $this->assertSame('lama', $existing->refresh()->note);
        $this->assertNull($existing->amount_a);
        $data = ReconciliationPaper::contents($this->annual->refresh());
        $this->assertCount(5, $data['rows']);
        $rows = collect($data['rows'])->keyBy('label');
        $this->assertNull($rows['Biaya promosi']['amount_b']);
        $this->assertNull($rows['Pendapatan lainnya']['amount_a']);
        $this->assertSame('30000000.00', $rows['Beban penyusutan']['remaining']);
        $this->assertSame([], $rows['Beban penyusutan']['breakdowns']);
        $this->open($this->annual)->call('example')->call('compare')->call('preview')->assertSee('0 pos baru')
            ->set('reviewed', true)->call('save')->assertHasErrors('paper');
        $this->assertSame(5, $this->annual->comparisons()->count());
    }

    public function test_invalid_mapping_and_real_multifile_csv_uploads(): void
    {
        $csv = static fn (string $name, string $row) => UploadedFile::fake()->createWithContent($name.'.csv', "Nomor;Tanggal;Kredit;Debit\n".$row."\n");
        $this->open()->set('left', [$csv('jurnal1', 'J-01;01/05/2023;12.300,10;100,15'), $csv('jurnal2', 'J-02;2023-05-02;;150,00')])
            ->set('right', [$csv('faktur', "J01;05/2023;12199.95;\nJ02;5;(150);")])
            ->call('prepare')->assertHasNoErrors()->assertSet('maps.0.subtract', 'D')
            ->set('maps.0.amount', 'A')->call('compare')->assertHasErrors('maps')
            ->set('maps.0.amount', 'C')->set('maps.2.enabled', false)->call('compare')->assertHasErrors('maps')
            ->set('maps.2.enabled', true)->call('compare')->assertSee('2 pasangan cocok')->call('preview')
            ->set('reviewed', true)->call('save')->assertHasNoErrors();
        $row = $this->monthly->comparisons()->sole();
        $this->assertSame('12049.95', $row->amount_a);
        $this->assertSame($row->amount_a, $row->amount_b);
        $this->assertStringContainsString('jurnal2.csv', $row->source_a);
    }

    public function test_version_change_and_expired_draft_prevent_writes(): void
    {
        $p = $this->open($this->annual)->call('example')->call('compare')->call('preview')->set('reviewed', true);
        $this->annual->increment('lock_version');
        $p->call('save')->assertSet('step', 'expired');
        $this->assertFalse($this->annual->comparisons()->exists());
        $p = $this->open()->call('example');
        $key = ReconciliationDraft::key($this->user->id, $this->monthly->id, $p->get('batch'));
        $this->assertStringNotContainsString('INV-122', Cache::get($key));
        $this->travel(31)->minutes();
        $p->call('compare')->assertSet('step', 'expired');
    }

    public function test_worker_aborts_after_access_is_revoked_and_rejects_other_sheets(): void
    {
        Queue::fake();
        $this->open(WorkingPaperSetup::initialize($this->project, 'A', 2023, $this->user->id))->assertForbidden();
        $this->open()->call('example')->call('assist');
        $job = Queue::pushed(AssistReconciliation::class)->first();
        $this->assertStringNotContainsString('PT Niaga', serialize($job));
        $this->project->update(['status' => 'completed']);
        app()->call([$job, 'handle']);
        Http::assertNothingSent();
        $this->open()->assertForbidden();
    }

    public function test_mapping_only_shares_headers_and_review_only_shares_aggregated_patterns(): void
    {
        $sent = [];
        Http::fake(function (Request $request) use (&$sent) {
            $payload = json_decode($request['input'][0]['content'][0]['text'], true, 10, JSON_THROW_ON_ERROR);
            $sent[] = $payload;
            $result = $payload['mode'] === 'mapping' ? [
                'S0' => ['ref' => 'A', 'date' => 'B', 'party' => 'C', 'amount' => 'D', 'subtract' => null],
                'S1' => ['ref' => 'B', 'date' => 'A', 'party' => 'C', 'amount' => 'D', 'subtract' => null],
            ] : array_fill_keys(array_keys($payload['input']), ['hypothesis' => 'Mungkin beda waktu.', 'check' => 'Cocokkan tanggal dokumen.']);

            return Http::response(['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($result)]]]]]);
        });
        $this->open()->call('example')->set('maps.0.ref', '')->call('assist')->assertSet('maps.0.ref', 'A')
            ->call('compare')->call('assist')->assertSee('Cocokkan tanggal dokumen.')
            ->call('toggleRow', '0-7')->assertSet('advice', []);
        $this->assertCount(2, $sent);
        $this->assertSame('Nomor invoice', $sent[0]['input']['S0']['columns']['A']);
        $this->assertSame(1, $sent[1]['input']['period']['jumlah']);
        foreach (['PT Niaga', 'Buku besar.csv', '100000000', 'INV-118', '29/11', 'PT Contoh Niaga'] as $value) {
            $this->assertStringNotContainsString($value, json_encode($sent, JSON_UNESCAPED_SLASHES));
        }
        Http::assertSent(fn (Request $request) => $request['store'] === false && $request['model'] === 'gpt-6.2-sol' && $request['text']['format']['strict']);
        $this->assertFalse($this->monthly->comparisons()->exists());
    }

    public function test_manual_reconciliation_remains_available_when_openai_fails(): void
    {
        Http::fake(['*' => Http::response([], 503)]);
        $this->open($this->annual)->call('example')->call('assist')->assertSee('Saran AI tidak tersedia')
            ->assertSet('requestId', null)->call('compare')->call('preview')->assertSet('step', 'preview');
    }

    public function test_xlsx_preserves_source_line_and_decimal_type_and_allows_disabling_a_worksheet(): void
    {
        $temp = tmpfile();
        try {
            $path = stream_get_meta_data($temp)['uri'];
            $writer = new Writer;
            $writer->openToFile($path);
            $writer->getCurrentSheet()->setName('Jurnal');
            $writer->addRow(Row::fromValues(['Laporan keuangan']));
            $writer->addRow(Row::fromValues(['Pos', 'Nilai']));
            $writer->addRow(Row::fromValues([null, null]));
            $writer->addRow(Row::fromValues(['Biaya', 1.234]));
            $writer->addRow(Row::fromValues(['Nihil', 0]));
            $writer->addNewSheetAndMakeItCurrent()->setName('Ringkasan');
            $writer->addRow(Row::fromValues(['Pos', 'Total']));
            $writer->addRow(Row::fromValues(['Nihil', 88]));
            $writer->close();
            $this->open($this->annual)->set('left', [UploadedFile::fake()->createWithContent('biaya.xlsx', file_get_contents($path))])
                ->set('right', [UploadedFile::fake()->createWithContent('spt.csv', "Pos;Nilai\nNihil;0\n")])
                ->call('prepare')->assertSet('maps.0.header', 2)->call('selectTable', 1)->set('maps.1.enabled', false)
                ->call('compare')->assertSee('Jurnal · baris 4')->assertSee('Data tidak valid')->assertSee('1 pos cocok')
                ->call('toggleRow', '0-4')->call('preview')->set('reviewed', true)->call('save')->assertHasNoErrors();
            $this->assertSame('0.00', $this->annual->comparisons()->sole()->amount_a);
        } finally {
            fclose($temp);
        }
    }

    public function test_unreliable_dates_missing_values_and_multiple_flags_are_kept_visible(): void
    {
        $files = ReconciliationInput::example(false, 2023);
        $columns = "Nomor;Tanggal;Pihak;Nilai\n";
        $files[0]['bytes'] = $columns."A;2023-02-28;PT Satu;15\n;02/03/2023;PT Dua;15\nX;31/02/2023;;40\nY;2024-01;;50\nZ;2023-01;PT Tiga;\n";
        $files[1]['bytes'] = $columns."A;2023-02-27;PT Dua;10\n;02/03/2023;PT Dua;15\n";
        $tables = ReconciliationInput::parse($files);
        $maps = array_map(fn ($table) => ReconciliationInput::guess($table, false), $tables);
        $r = TransactionMatcher::compare($tables, $maps, false, 2023);
        $this->assertSame(3, $r['counts']['invalid']);
        foreach (['party', 'date', 'amount', 'candidate'] as $flag) {
            $this->assertSame(1, $r['counts'][$flag]);
        }
        $this->assertSame(0, $r['counts']['match']);
        $this->assertSame('30.00', $r['totals']['a']);
        $this->assertNotEmpty($r['issues']);
        $this->assertSame('-1234.50', (string) TransactionMatcher::money('Rp (1.234,50)'));
    }

    public function test_identical_files_rejected_even_if_renamed(): void
    {
        $files = ReconciliationInput::example(true, 2023);
        $files[0]['bytes'] = $files[1]['bytes'];
        $this->expectException(ValidationException::class);
        ReconciliationInput::parse($files);
    }

    public function test_missing_reference_only_suggests_a_unique_counterpart_and_never_decides_a_match(): void
    {
        $files = ReconciliationInput::example(false, 2023);
        $files[0]['bytes'] = "Rekap Desember\n\nNomor;Tanggal;Pihak;Nilai\n;02 Des 2023;PT Satu;100\n;02 Des 2023;PT Dua;200\n";
        $files[1]['bytes'] = "Nomor;Tanggal;Pihak;Nilai\nAAA;02/12/2023;PT Satu;100\nBBB;02/12/2023;PT Dua;200\nCCC;02/12/2023;PT Dua;200\n";
        $tables = ReconciliationInput::parse($files);
        $maps = array_map(fn ($table) => ReconciliationInput::guess($table, false), $tables);
        $this->assertSame(3, $maps[0]['header']);
        $report = TransactionMatcher::compare($tables, $maps, false, 2023);
        $this->assertSame('AAA', $report['results'][0]['label']);
        $this->assertSame(1, $report['counts']['candidate']);
        $this->assertSame(1, $report['counts']['only_a']);
        $this->assertSame(2, $report['counts']['only_b']);
        $this->assertSame(0, $report['counts']['match']);
        $this->assertSame('-200.00', $report['totals']['difference']);
    }

    public function test_csv_escapes_formula_like_text_and_keeps_signed_amounts(): void
    {
        $p = $this->open($this->annual)
            ->set('left', [UploadedFile::fake()->createWithContent('lk.csv',"Pos;Nilai\n=1+1;-100\n")])
            ->set('right',[UploadedFile::fake()->createWithContent('spt.csv',"Pos;Nilai\n=1+1;-99\n")])
            ->call('prepare')->call('compare')->call('downloadCsv')->assertFileDownloaded('rekonsiliasi-K-1-2023.csv');
        $csv = base64_decode($p->effects['download']['content']);
        $this->assertStringContainsString(";'=1+1;",$csv);
        $this->assertStringContainsString(';-100.00;',$csv);
    }
}
