<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Jobs\ReviewEvidence;
use App\Livewire\Projects\Components\EvidenceReviewPanel;
use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\Client;
use App\Models\ClientDocument;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\AI\EvidenceContext;
use App\Services\AI\EvidenceReview;
use App\Services\AI\EvidenceTable;
use App\Services\AI\Sp2dkPdf;
use App\Services\Projects\WorkingPaperSetup;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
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

final class EvidenceWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    private User $user;

    private WorkingPaper $paper;

    private WorkingPaper $source;

    private CaseIssue $issue;

    private CaseEvidence $pdf;

    private CaseEvidence $csv;

    private const PDF = '%PDF-1.4 synthetic-test-only';

    private const CSV = "Referensi;DPP\n\nNR-35;35000000\n";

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
            'department_id' => $this->workspaceFixture()->department_id, 'client_id' => $client->id, 'name' => 'Audit simulasi',
            'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth(),
        ]));
        $this->source = WorkingPaperSetup::initialize($this->project, 'A', 2023, $this->user->id)->refresh();
        $this->paper = WorkingPaperSetup::initialize($this->project, 'B', 2023, $this->user->id)->refresh();
        $this->issue = CaseIssue::create([
            'project_id' => $this->project->id, 'number' => 1, 'title' => 'Selisih DPP',
            'djp_question' => 'Jelaskan selisih Desember', 'amount_type' => 'tax_base', 'disputed_amount' => '150000000',
        ]);
        $this->source->explanations()->create(['case_issue_id' => $this->issue->id, 'facts' => 'Data internal privat']);
        $this->pdf = $this->file('B-1', 'rahasia.pdf', self::PDF);
        $this->csv = $this->file('B-2', 'retur.csv', self::CSV);
        $this->mock(Sp2dkPdf::class, function ($mock) {
            $mock->shouldReceive('pages')->with(self::PDF)->andReturn(2);
            $mock->shouldReceive('pageTexts')->with(self::PDF)->andReturn(['', 'BA-118 DPP Rp100.000.000, hanya untuk pemeriksaan lokal.']);
        });
    }

    private function file(string $code, string $name, string $body): CaseEvidence
    {
        $path = "working-papers/{$this->project->id}/uploads/$name";
        Storage::disk('local')->put($path, $body);

        return CaseEvidence::create([
            'project_id' => $this->project->id, 'index_code' => $code, 'origin' => 'client',
            'name' => $name, 'file_path' => $path, 'proves' => 'Catatan lama',
        ]);
    }

    private function analysis(array $overrides = []): void
    {
        $result = array_replace_recursive([
            'summary' => 'Perbedaan waktu dan retur.', 'next' => 'Periksa SPT Januari.',
            'findings' => [
                ['title' => 'Penyerahan barang', 'description' => 'Penyerahan terjadi pada Januari.', 'kind' => 'support',
                    'amount' => '100000000', 'citations' => [
                        ['ref' => 'B-1/P2', 'quote' => 'BA-118'], ['ref' => 'B-1/P2', 'quote' => 'DPP Rp100.000.000'],
                    ]],
                ['title' => 'Retur', 'description' => 'NR-35 tercatat.', 'kind' => 'support', 'amount' => '35000000',
                    'citations' => [['ref' => 'B-2/S1/R3', 'quote' => 'Teks dari model yang tidak boleh dipakai']]],
            ],
        ], $overrides);
        Http::fake(['https://api.openai.com/v1/responses' => Http::response([
            'status' => 'completed', 'output' => [['type' => 'message', 'content' => [
                ['type' => 'output_text', 'text' => json_encode($result)],
            ]]],
        ])]);
    }

    private function open(): Testable
    {
        return Livewire::test(EvidenceReviewPanel::class, ['paperId' => $this->paper->id])->call('open');
    }

    private function ready(): Testable
    {
        return $this->open()->set('files', [(string) $this->pdf->id, (string) $this->csv->id])
            ->call('prepare')->assertHasNoErrors()->assertSet('step', 'ready');
    }

    private function pageUrl(int $page = 2, ?CaseEvidence $file = null): string
    {
        return route('projects.evidence.page', [
            'project' => $this->project->id, 'evidence' => ($file ?? $this->pdf)->id,
            'page' => $page, 'v' => hash('sha256', self::PDF),
        ], false);
    }

    public function test_cited_page_is_previewed_once_with_the_original_pdf_and_table_links_preserved(): void
    {
        $this->analysis();
        $this->mock(Sp2dkPdf::class, function ($mock) {
            $mock->shouldReceive('pages')->with(self::PDF)->andReturn(2);
            $mock->shouldReceive('pageTexts')->with(self::PDF)->andReturn(['', '']);
            $mock->shouldReceive('page')->once()->with(self::PDF, 2)->andReturn('page-two');
        });
        $panel = $this->ready()->call('analyze')->assertSet('step', 'review')
            ->assertSee('Pratinjau B-1 halaman 2')->assertSee('Buka PDF halaman 2')
            ->assertSee('Teks halaman tidak tersedia')->assertSee('Unduh tabel asli');
        $url = $this->pageUrl();
        $this->assertSame(1, substr_count($panel->html(), 'data-preview="'.$url.'"'));
        $this->assertStringNotContainsString($this->pdf->file_path, $panel->html());
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertContent('page-two');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        Http::assertSentCount(1);
    }

    public function test_preview_rejects_other_clients_invalid_pages_non_pdf_and_replaced_bytes(): void
    {
        $url = $this->pageUrl();
        $this->get($this->pageUrl(0))->assertNotFound();
        $this->get($this->pageUrl(3))->assertNotFound();
        $this->get($this->pageUrl(1, $this->csv))->assertNotFound();
        Storage::disk('local')->put($this->pdf->file_path, '%PDF-1.4 changed');
        $this->get($url)->assertStatus(409);

        Storage::fake('public');
        Storage::disk('public')->put('linked/document.pdf', self::PDF);
        $other = Client::withoutEvents(fn () => Client::create(['name' => 'Klien lain', 'status' => 'Active']));
        $doc = ClientDocument::withoutEvents(fn () => ClientDocument::create([
            'client_id' => $other->id, 'file_path' => 'linked/document.pdf', 'original_filename' => 'document.pdf',
        ]));
        $this->pdf->update(['file_path' => null, 'client_document_id' => $doc->id]);
        $this->get($url)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_preview_rechecks_staff_access_and_editable_version(): void
    {
        $url = $this->pageUrl();
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs($this->user);
        $this->paper->forceFill(['status' => 'submitted'])->save();
        $this->get($url)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_explicit_consent_checked_citations_and_reviewed_notes(): void
    {
        $this->file('B-3', 'secret.csv', 'Berkas lain yang sangat rahasia');
        $this->analysis();
        $panel = $this->ready()->assertSee('2 halaman')->assertSee('2 baris');
        Http::assertNothingSent();
        $panel->call('analyze')->assertSet('step', 'review')->assertSee('Hlm. 2')->assertSee('Baris 3')
            ->assertSee('NR-35')->assertDontSee('Teks dari model yang tidak boleh dipakai')->assertSee('Rp0')
            ->assertSee('Kutipan ditemukan')->assertDontSee('hanya untuk pemeriksaan lokal');
        Http::assertSent(function (Request $r) {
            $input = json_encode($r['input']);

            return $r['store'] === false && $r['text']['format']['strict'] === true && $r['model'] === 'gpt-6.2-sol'
                && str_contains($input, 'NR-35') && str_contains($input, base64_encode(self::PDF))
                && ! str_contains($input, 'rahasia') && ! str_contains($input, 'Data internal privat');
        });
        $key = ReviewEvidence::key($this->user->id, $panel->get('requestId'));
        $this->assertStringNotContainsString('Perbedaan waktu', Cache::get($key));
        $panel->set('selected', ['0', '1'])->assertSee('Rp135.000.000')->assertSee('Rp15.000.000')
            ->call('draftNotes')->assertSet('step', 'notes')->call('save')->assertHasErrors('reviewed');
        $this->assertSame('Catatan lama', $this->pdf->refresh()->proves);
        $this->assertSame(0, $this->issue->evidence()->count());
        $panel->set('include', ['B-1'])->set('notes.B-1', 'Catatan hasil pemeriksaan BA-118.')
            ->set('reviewed', true)->call('save')->assertHasNoErrors()->assertDispatched('evidence-reviewed');
        $this->assertSame("Catatan lama\n\nCatatan hasil pemeriksaan BA-118.", $this->pdf->refresh()->proves);
        $this->assertSame('Catatan lama', $this->csv->refresh()->proves);
        $this->assertSame([$this->pdf->id], $this->issue->evidence()->get()->modelKeys());
        $this->assertSame(1, $this->paper->refresh()->lock_version);
        $this->assertSame(1, $this->source->refresh()->lock_version);
        $this->assertSame('150000000.00', $this->issue->refresh()->disputed_amount);
        $this->assertFalse(Cache::has($key));
        Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'B'])
            ->dispatch('evidence-reviewed', paperId: $this->paper->id)->assertSee('Catatan hasil pemeriksaan BA-118.');
    }

    public function test_prevents_double_counting_same_page_across_findings_but_allows_multiple_quotes(): void
    {
        $finding = ['amount' => '7.05', 'citations' => [['ref' => 'B-1/P1'], ['ref' => 'B-1/P1']]];
        $this->assertSame(['total' => '7.05', 'remaining' => '9999999999999992.94'],
            EvidenceReview::totals([$finding], [0], '9999999999999999.99'));
        $this->expectException(ValidationException::class);
        EvidenceReview::totals([$finding, $finding], [0, 1], '100');
    }

    public function test_djp_and_amount_absent_from_original_row_are_excluded(): void
    {
        $this->pdf->update(['origin' => 'djp']);
        $this->analysis(['findings' => [1 => ['amount' => '35000001']]]);
        $this->ready()->call('analyze')->assertSet('step', 'review')->assertDontSee('Perhitungkan Rp')
            ->set('selected', ['0'])->call('draftNotes')->assertHasErrors('selected');
    }

    public function test_no_nominal_remains_unknown_and_still_allows_notes(): void
    {
        $this->issue->update(['disputed_amount' => null]);
        $this->analysis();
        $this->ready()->call('analyze')->assertSee('Nilai DJP belum disebutkan')->assertDontSee('Perhitungkan Rp')
            ->call('draftNotes')->assertSet('step', 'notes');
    }

    public function test_broken_row_reference_rejects_entire_response(): void
    {
        $this->analysis(['findings' => [1 => ['citations' => [['ref' => 'B-2/S1/R2']]]]]);
        $this->ready()->call('analyze')->assertSet('step', 'failed')->assertDontSee('Penyerahan terjadi');
    }

    public function test_pdf_amount_missing_from_page_is_not_a_candidate_even_when_quoted_by_model(): void
    {
        $this->analysis(['findings' => [['amount' => '79000000', 'citations' => [
            ['ref' => 'B-1/P2', 'quote' => 'DPP Rp79.000.000'],
        ]]]]);
        $this->ready()->call('analyze')->assertSet('step', 'review')->assertSee('tidak ditemukan persis')
            ->assertDontSee('Perhitungkan Rp79.000.000')->assertSee('Perhitungkan Rp35.000.000')
            ->assertSee('Judul kolom dari baris 1');
    }

    public function test_excess_and_a_changed_file_after_preview_force_a_new_selection(): void
    {
        $this->analysis();
        $this->issue->update(['disputed_amount' => '100000000']);
        $panel = $this->ready()->call('analyze')->set('selected', [0, 1])->call('draftNotes')
            ->assertHasErrors('selected')->assertSet('step', 'review');
        $panel->set('selected', [0])->call('draftNotes')->assertSet('step', 'notes')->call('back')
            ->call('changeFiles')->call('prepare');
        Storage::disk('local')->put($this->csv->file_path, "nomor;DPP\nA;10\n");
        $panel->call('analyze')->assertSet('step', 'stale');
        Http::assertSentCount(1);
    }

    public function test_expired_result_and_changed_sources_cannot_be_applied(): void
    {
        $this->analysis();
        $panel = $this->ready()->call('analyze')->call('draftNotes')->set('reviewed', true);
        $this->source->increment('lock_version');
        $panel->call('save')->assertHasErrors('files')->assertSet('step', 'stale');
        $this->assertSame('Catatan lama', $this->pdf->refresh()->proves);
        $this->assertFalse($this->issue->evidence()->exists());
        $next = $this->ready()->call('analyze')->call('draftNotes')->set('reviewed', true);
        Cache::forget(ReviewEvidence::key($this->user->id, $next->get('requestId')));
        $next->call('save')->assertSet('step', 'expired');
    }

    public function test_long_note_rolls_back_other_file_and_preserves_links(): void
    {
        $this->analysis();
        $this->ready()->call('analyze')->call('draftNotes')->set('reviewed', true)
            ->set('notes.B-2', str_repeat('x', 2998))->call('save')->assertHasErrors('notes');
        $this->assertFalse($this->issue->evidence()->exists());
        $this->assertSame('Catatan lama', $this->pdf->refresh()->proves);
    }

    public function test_worker_detects_replaced_file_and_revoked_permission(): void
    {
        Queue::fake();
        $panel = $this->ready()->call('analyze')->assertSet('step', 'pending');
        $job = Queue::pushed(ReviewEvidence::class)->first();
        $this->assertStringNotContainsString('NR-35', serialize($job));
        Storage::disk('local')->put($this->csv->file_path, 'changed');
        app()->call([$job, 'handle']);
        $panel->call('checkProgress')->assertSet('step', 'stale');
        Storage::disk('local')->put($this->csv->file_path, self::CSV);
        $this->ready()->call('analyze');
        $this->project->update(['status' => 'completed']);
        app()->call([Queue::pushed(ReviewEvidence::class)->last(), 'handle']);
        Http::assertNothingSent();
        $this->open()->assertForbidden();
    }

    public function test_foreign_paper_issue_and_storage_key_are_rejected(): void
    {
        $this->open()->call('chooseIssue', $this->issue->id + 1000000)->assertStatus(422);
        $this->open()->set('files', [$this->pdf->id + 100000])->call('prepare')->assertForbidden();
        $this->pdf->update(['file_path' => 'working-papers/99999999/uploads/secrets.pdf']);
        $this->open()->set('files', [$this->pdf->id])->call('prepare')->assertHasErrors('files');
        $this->paper->update(['tax_year' => 2024]);
        $this->open()->assertSee('Isi poin di lembar A-1');
        $this->paper->forceFill(['status' => 'approved'])->save();
        $this->open()->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_duplicate_or_missing_file_blocks_request(): void
    {
        Storage::disk('local')->put($this->csv->file_path, self::PDF);
        $this->open()->set('files', [$this->pdf->id, $this->csv->id])->call('prepare')->assertHasErrors('files');
        Storage::disk('local')->delete($this->pdf->file_path);
        $this->open()->set('files', [$this->pdf->id])->call('prepare')->assertHasErrors('files');
        Http::assertNothingSent();
    }

    public function test_linked_document_is_scoped_to_project_client_before_and_after_preview(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('client/receipts.csv', self::CSV);
        $doc = ClientDocument::withoutEvents(fn () => ClientDocument::create([
            'client_id' => $this->project->client_id, 'user_id' => $this->user->id,
            'file_path' => 'client/receipts.csv', 'original_filename' => 'receipts.csv',
        ]));
        $this->csv->update(['file_path' => null, 'client_document_id' => $doc->id]);
        $preview = $this->ready();
        $other = Client::withoutEvents(fn () => Client::create(['name' => 'Klien lain', 'status' => 'Active']));
        ClientDocument::withoutEvents(fn () => $doc->update(['client_id' => $other->id]));
        $preview->call('analyze')->assertSet('step', 'stale');
        $this->open()->set('files', [$this->csv->id])->call('prepare')->assertHasErrors('files');
        Http::assertNothingSent();
    }

    public function test_disabled_feature_and_foreign_workspace_block_analysis(): void
    {
        config(['services.openai.working_papers' => false]);
        $this->open()->assertForbidden();
        config(['services.openai.working_papers' => true]);
        $this->actingAs(User::factory()->create());
        $this->open()->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_xlsx_keeps_physical_row_numbers_zero_and_skips_hidden_sheets(): void
    {
        $temp = tmpfile();
        try {
            $path = stream_get_meta_data($temp)['uri'];
            $writer = new Writer;
            $writer->openToFile($path);
            $writer->getCurrentSheet()->setName('Jurnal');
            $writer->addRow(Row::fromValues(['Nomor', 'DPP']));
            $writer->addRow(Row::fromValues([null, null]));
            $writer->addRow(Row::fromValues(['INV-1', 0]));
            $writer->addNewSheetAndMakeItCurrent()->setName('Tersembunyi')->setIsVisible(false);
            $writer->addRow(Row::fromValues(['Privat']));
            $writer->close();
            $file = $this->file('B-3', 'jurnal.xlsx', file_get_contents($path));
            $packet = (new EvidenceContext($this->paper->id, $this->user))->packet($this->issue->id, [$file->id]);
            $this->assertSame(['B-3/S1/R1', 'B-3/S1/R3'], array_keys($packet['sources']));
            $this->assertSame('0', $packet['sources']['B-3/S1/R3']['cells']['B']);
            $this->assertStringNotContainsString('Privat', json_encode($packet['parts']));
        } finally {
            fclose($temp);
        }
    }

    public function test_unreadable_or_oversize_table_never_sent(): void
    {
        $this->expectException(ValidationException::class);
        app(EvidenceTable::class)->read(str_repeat("nr,3500\n", 1001), 'csv', 'B-3');
    }
}
